"""Receive autonomous OLT uploads. The chroot directory, never the filename, identifies the device."""

import json
import fcntl
from concurrent.futures import ThreadPoolExecutor, wait, FIRST_COMPLETED
import logging
import os
import re
import stat
import time
import uuid
from pathlib import Path

from drivers.mikrotik_ssh import BackupError
from ftp_incoming import RESERVED, directory, quarantine
from storage import analyze_huawei_content_stream, hash_received_file, store, store_file, validate_received_file_integrity


TOKEN = re.compile(r'[a-f0-9]{32}\.json\Z')

# STABILIZATION-1 (P1 finding, V1 lesson): discovery previously relied only on
# the size/mtime stability window below — a file that lands with one of these
# well-known "still transferring" suffixes (some FTP clients/servers use them
# for an in-flight upload, then rename atomically on completion) could go
# stable mid-transfer if the transfer stalls for longer than stable_seconds,
# and get claimed/stored as a "succeeded" truncated backup. V1
# (backup_manager/ftp_pipeline.py TEMP_SUFFIXES) filters these at discovery
# time in addition to its own stability window — same defense-in-depth here.
# This is a discovery-time skip, not a rejection: a file with one of these
# suffixes is simply never considered until (if ever) it's renamed away from
# it, exactly like a dotfile is already skipped by RESERVED/safe_name.
IN_PROGRESS_SUFFIXES = ('.part', '.tmp', '.partial', '.filepart', '.upload')
PURE_FTPD_UPLOAD_PREFIX = '.pureftpd-upload.'
UNMATCHED_REPROCESS_LOGGED = set()


def in_progress_name(name):
    lowered = name.lower()
    return lowered.startswith(PURE_FTPD_UPLOAD_PREFIX) or lowered.endswith(IN_PROGRESS_SUFFIXES)


def safe_name(name):
    try:
        return (name not in ('.', '..') and len(name.encode('utf-8')) <= 255 and
                not any(ord(char) < 32 or ord(char) == 127 or char in '/\\' for char in name))
    except UnicodeError:
        return False


def incoming_files(home, nested=True):
    """Yield files beneath an account home without treating FTP-created folders as uploads."""
    def walk(folder, remaining):
        try:
            children = list(folder.iterdir())
        except (FileNotFoundError, NotADirectoryError, PermissionError):
            return
        for child in children:
            try:
                info = child.lstat()
            except FileNotFoundError:
                continue
            if stat.S_ISDIR(info.st_mode):
                if remaining and safe_name(child.name):
                    try:
                        if child.resolve(strict=True).is_relative_to(home) and not child.is_symlink():
                            yield from walk(child, remaining - 1)
                    except (FileNotFoundError, NotADirectoryError, PermissionError):
                        continue
                continue
            yield child

    yield from walk(home, 2 if nested else 0)


def identity(info):
    return info.st_dev, info.st_ino, info.st_size, info.st_mtime_ns, info.st_nlink, info.st_mode


def stage_directory(root_name):
    root = Path(root_name).resolve(strict=True)
    stage = root / 'processing'
    if stage.is_symlink():
        raise BackupError('FTP_STORAGE_FAILED')
    stage.mkdir(mode=0o700, exist_ok=True)
    if not stage.resolve().is_relative_to(root):
        raise BackupError('FTP_STORAGE_FAILED')
    return stage


def sync_directory(path):
    fd = os.open(path, os.O_RDONLY | os.O_DIRECTORY)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


# V1 lesson (backup_manager/ftp_importer.py): a file claimed into 'processing'
# with no path back to 'waiting_stable' retries forever if it can never
# succeed (e.g. Laravel unreachable for days, or a permanently malformed
# sidecar) — nothing there ever gives up. Cap it: after this many failed scan
# cycles, quarantine instead of retrying again.
MAX_PROCESSING_RETRIES = 20


def save_record(metadata, record):
    temporary = metadata.with_name('.' + metadata.name + '.' + uuid.uuid4().hex)
    fd = os.open(temporary, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    try:
        with os.fdopen(fd, 'w', encoding='utf-8') as handle:
            json.dump(record, handle)
            handle.flush()
            os.fsync(handle.fileno())
        os.replace(temporary, metadata)
        sync_directory(metadata.parent)
    finally:
        temporary.unlink(missing_ok=True)


def store_claimed(storage_root, base_relative, data, job_id):
    # An execution-specific name also covers a crash after publication but
    # before the sidecar is saved. Never reuse another execution's base file.
    base = Path(base_relative)
    relative = str(base.with_name(f'{base.stem}-exec-{job_id}{base.suffix}'))
    root = Path(storage_root).resolve(strict=True)
    target = root / relative
    if not target.resolve(strict=False).is_relative_to(root):
        raise BackupError('FTP_STORAGE_FAILED')
    cursor = root
    for part in Path(relative).parts:
        cursor = cursor / part
        if cursor.is_symlink():
            raise BackupError('FTP_STORAGE_FAILED')
    if target.exists():
        cleanup_publication_link(target, '.partial-')
        existing, _ = validate_received_file_integrity(target)
        if existing != data:
            raise BackupError('FTP_STORAGE_FAILED')
        return relative
    return store(storage_root, relative, data, 'ftp')


def store_claimed_stream(storage_root, base_relative, staged, expected_identity, job_id):
    base = Path(base_relative)
    relative = str(base.with_name(f'{base.stem}-exec-{job_id}{base.suffix}'))
    root = Path(storage_root).resolve(strict=True)
    target = root / relative
    size, digest = hash_received_file(staged, expected_identity)
    if target.exists():
        cleanup_publication_link(target, '.partial-')
        existing_size, existing_digest = hash_received_file(target, identity(target.lstat()))
        if (existing_size, existing_digest) != (size, digest):
            raise BackupError('FTP_STORAGE_FAILED')
        return relative, digest, size
    stored_relative, stored_digest, stored_size = store_file(storage_root, relative, staged, expected_identity)
    if (stored_digest, stored_size) != (digest, size):
        raise BackupError('FTP_FILE_INVALID')
    return stored_relative, digest, size


def cleanup_publication_link(target, prefix):
    """Recover a crash between exclusive link publication and temp unlink."""
    published = target.lstat()
    if not stat.S_ISREG(published.st_mode) or published.st_nlink != 2:
        return
    for temporary in target.parent.iterdir():
        if not temporary.name.startswith(prefix):
            continue
        info = temporary.lstat()
        if stat.S_ISREG(info.st_mode) and (info.st_dev, info.st_ino) == (published.st_dev, published.st_ino):
            temporary.unlink()
            sync_directory(target.parent)
            return


def remember_failure(root_name, staged, metadata, record, error, receipt):
    code = error.code if isinstance(error, BackupError) else 'FTP_PROCESSING_RETRY'
    record['retry_count'] = int(record.get('retry_count', 0)) + 1
    record['last_error'] = code
    record['last_attempt_at'] = int(time.time())
    if record['retry_count'] > MAX_PROCESSING_RETRIES:
        quarantine(root_name, staged, 'processing_retry_exhausted', device_id=record.get('device_id'),
                   ftp_account_id=record.get('account_id'), original_filename=record.get('original_filename'))
        metadata.unlink(missing_ok=True)
        logging.error(json.dumps({'event': 'ftp_processing_retry_exhausted', 'claim_token': metadata.stem,
                                  'account_id': record.get('account_id'), 'attempts': record['retry_count'], 'code': code}))
        return
    save_record(metadata, record)
    if receipt and record.get('purpose') == 'file_server' and record.get('account_id'):
        try:
            receipt(record['account_id'], metadata.stem, record['original_filename'], record['received_at'],
                    'processing', record['identity'][2], '-', '-', code)
        except Exception:
            pass  # The durable sidecar remains the retry record while the database is unavailable.
    logging.error(json.dumps({'event': 'ftp_processing_retry', 'claim_token': metadata.stem,
                              'account_id': record.get('account_id'), 'attempt': record['retry_count'], 'code': code}))


def claim(root_name, path, info, device_id, account_id=None, purpose='backup', account_uuid=None):
    stage = stage_directory(root_name)
    token = uuid.uuid4().hex
    staged = stage / token
    metadata = stage / (token + '.json')
    record = {'device_id': device_id, 'account_id': account_id, 'purpose': purpose, 'account_uuid': account_uuid,
              'original_filename': path.name,
              'received_at': int(info.st_mtime), 'identity': identity(info)}
    # Metadata precedes the rename, so a restart can recover every claimed file.
    with metadata.open('x', encoding='utf-8') as handle:
        os.chmod(metadata, 0o600)
        json.dump(record, handle)
        handle.flush()
        os.fsync(handle.fileno())
    sync_directory(stage)
    os.replace(path, staged)
    sync_directory(stage)
    sync_directory(path.parent)
    if identity(staged.lstat()) != identity(info):
        quarantine(root_name, staged, 'changed_during_claim', device_id=device_id, ftp_account_id=account_id,
                   original_filename=path.name)
        metadata.unlink()
        return None
    return staged, metadata, record


def reprocess_quarantined(root_name, requests, acknowledge):
    """Return only explicitly requested, unambiguous policy rejections to processing."""
    root = Path(root_name).resolve(strict=True)
    quarantine_dir = root / 'quarantine'
    if not quarantine_dir.is_dir() or quarantine_dir.is_symlink():
        return
    stage = stage_directory(root_name)
    sidecars = list(quarantine_dir.glob('*.json'))
    request_keys = [(item.get('account_id'), item.get('device_id'), item.get('filename'),
                     item.get('received_at'), item.get('size')) for item in requests]
    for request in requests:
        token = request.get('token')
        if not isinstance(token, str) or not re.fullmatch(r'[a-f0-9]{32}', token):
            continue
        filename = request.get('filename')
        if not isinstance(filename, str) or not safe_name(filename) or (stage / token).exists():
            continue
        request_key = (request.get('account_id'), request.get('device_id'), filename,
                       request.get('received_at'), request.get('size'))
        if request_keys.count(request_key) != 1:
            continue
        matches = []
        for sidecar in sidecars:
            payload = sidecar.with_suffix('.quarantine')
            try:
                if sidecar.is_symlink():
                    continue
                info = payload.lstat()
                if not stat.S_ISREG(info.st_mode) or info.st_nlink != 1:
                    continue
                details = json.loads(sidecar.read_text(encoding='utf-8'))
                if (details.get('reason') == 'missing_backup_policy' and
                    details.get('ftp_account_id') == request.get('account_id') and
                    details.get('device_id') == request.get('device_id') and
                    details.get('original_filename') == filename and
                    int(info.st_mtime) == request.get('received_at') and
                    info.st_size == request.get('size')):
                    matches.append((sidecar, payload, info))
            except (OSError, ValueError, TypeError, json.JSONDecodeError):
                continue
        if len(matches) != 1:
            if request.get('id') not in UNMATCHED_REPROCESS_LOGGED:
                if len(UNMATCHED_REPROCESS_LOGGED) >= 1024:
                    UNMATCHED_REPROCESS_LOGGED.clear()
                UNMATCHED_REPROCESS_LOGGED.add(request.get('id'))
                logging.warning(json.dumps({'event': 'ftp_reprocess_unmatched', 'receipt_id': request.get('id'),
                                            'matches': len(matches)}))
            continue
        sidecar, payload, info = matches[0]
        metadata = stage / (token + '.json')
        if metadata.exists() or metadata.is_symlink():
            continue
        record = {'device_id': request['device_id'], 'account_id': request['account_id'],
                  'purpose': 'backup', 'original_filename': filename,
                  'received_at': request['received_at'], 'identity': identity(info)}
        save_record(metadata, record)
        os.replace(payload, stage / token)
        sync_directory(stage)
        sync_directory(quarantine_dir)
        sidecar.unlink()
        acknowledge(request['id'], token)
        sidecars.remove(sidecar)
        logging.info(json.dumps({'event': 'ftp_reprocess_claimed', 'receipt_id': request['id'],
                                 'account_id': request['account_id']}))


def process(root_name, storage_root, staged, metadata, record, receive, complete, fail, receipt=None):
    token = staged.name
    device_id = record['device_id']
    filename = record['original_filename']
    account_id = record.get('account_id')
    if record.get('purpose') == 'file_server':
        process_file_server(root_name, storage_root, staged, metadata, record, receipt)
        return
    response = receive(device_id, token, filename, record['received_at'])
    if response is None or response.get('status') == 'rejected':
        reason = (response or {}).get('error_code', 'invalid_account')
        account_id = (response or {}).get('ftp_account_id') or account_id
        size = record['identity'][2] if identity(staged.lstat()) == tuple(record['identity']) else 0
        quarantine(root_name, staged, reason, device_id=device_id, ftp_account_id=account_id, original_filename=filename)
        if receipt and account_id:
            receipt(account_id, token, filename, record['received_at'], 'quarantined', size, '-', '-', reason)
        metadata.unlink()
        return
    job_id = response['id']
    account_id = response.get('ftp_account_id') or account_id
    if response['status'] == 'succeeded':
        if receipt and account_id:
            size, digest = hash_received_file(staged, record['identity'])
            receipt(account_id, token, filename, record['received_at'], 'stored', size, digest,
                    record.get('relative_path', response['relative_path']), '-')
        staged.unlink()
        metadata.unlink()
        return
    if response['status'] != 'running':
        quarantine(root_name, staged, 'processing_failed', device_id=device_id,
                   ftp_account_id=account_id, original_filename=filename)
        if receipt and account_id:
            receipt(account_id, token, filename, record['received_at'], 'quarantined', record['identity'][2], '-', '-', 'processing_failed')
        metadata.unlink()
        return
    try:
        relative, digest, size = store_claimed_stream(storage_root, response['relative_path'], staged, record['identity'], job_id)
        record['relative_path'] = relative
        save_record(metadata, record)
        complete(job_id, relative)
        if receipt and account_id:
            receipt(account_id, token, filename, record['received_at'], 'stored', size, digest, relative, '-')
    except BackupError as error:
        reason = 'invalid_file' if error.code in ('FTP_FILE_INVALID', 'ARTIFACT_INVALID') else 'processing_failed'
        quarantine(root_name, staged, reason, device_id=device_id,
                   ftp_account_id=account_id, original_filename=filename)
        metadata.unlink()
        fail(job_id, 'FTP_FILE_INVALID' if reason == 'invalid_file' else 'FTP_STORAGE_FAILED')
        if receipt and account_id:
            receipt(account_id, token, filename, record['received_at'], 'quarantined', info.st_size if 'info' in locals() else 0, '-', '-', reason)
        return
    # If DB completion fails, leave the stage and claim token for restart/retry.
    try:
        analysis = analyze_huawei_content_stream(staged)
        logging.info(json.dumps({'event': 'ftp_received', 'execution_id': job_id, 'device_id': device_id,
                                 'content_analysis_status': analysis['status'], 'content_analysis_message': analysis['message']}))
    except Exception:
        logging.warning(json.dumps({'event': 'ftp_content_analysis_unavailable', 'execution_id': job_id}))
    staged.unlink()
    metadata.unlink()


def process_file_server(root_name, storage_root, staged, metadata, record, receipt):
    if receipt is None or record.get('account_id') is None:
        raise BackupError('FTP_STORAGE_FAILED')
    token = staged.name
    account_id = record['account_id']
    filename = record['original_filename']
    if not re.fullmatch(r'[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}', str(record.get('account_uuid'))):
        raise BackupError('FTP_STORAGE_FAILED')
    receipt(account_id, token, filename, record['received_at'], 'processing', record['identity'][2], '-', '-', '-')
    try:
        size, digest = hash_received_file(staged, record['identity'])
        root = Path(storage_root).resolve(strict=True)
        target_dir = root / 'ftp-files' / record['account_uuid']
        if target_dir.parent.is_symlink() or target_dir.is_symlink():
            raise BackupError('FTP_STORAGE_FAILED')
        target_dir.mkdir(parents=True, exist_ok=True, mode=0o700)
        if not target_dir.resolve().is_relative_to(root):
            raise BackupError('FTP_STORAGE_FAILED')
        relative = 'ftp-files/' + record['account_uuid'] + '/' + token
        target = root / relative
        if target.exists() or target.is_symlink():
            cleanup_publication_link(target, '.partial-')
            stored_size, stored_digest = hash_received_file(target, identity(target.lstat()))
            if (stored_size, stored_digest) != (size, digest):
                raise BackupError('FTP_STORAGE_FAILED')
        else:
            _, stored_digest, stored_size = store_file(storage_root, relative, staged, record['identity'])
            if (stored_size, stored_digest) != (size, digest):
                raise BackupError('FTP_FILE_INVALID')
        receipt(account_id, token, filename, record['received_at'], 'stored', size, digest, relative, '-')
    except BackupError as error:
        receipt(account_id, token, filename, record['received_at'], 'quarantined', 0, '-', '-', error.code)
        quarantine(root_name, staged, 'invalid_file' if error.code == 'FTP_FILE_INVALID' else 'processing_failed', ftp_account_id=account_id, original_filename=filename)
        metadata.unlink()
        return
    staged.unlink()
    metadata.unlink()


def _scan(root_name, storage_root, stable_seconds, observed, expected, receive, complete, fail, accounts, receipt, homes, processor):
    root = Path(root_name).resolve(strict=True)
    stage = stage_directory(root_name)
    for metadata in list(stage.iterdir()):
        if not TOKEN.fullmatch(metadata.name) or metadata.is_symlink():
            continue
        staged = stage / metadata.stem
        if not staged.exists() and not staged.is_symlink():
            metadata.unlink()  # Crash before the rename; the source is still in incoming.
            continue
        try:
            record = json.loads(metadata.read_text(encoding='utf-8'))
            processor(root_name, storage_root, staged, metadata, record, receive, complete, fail, receipt)
        except Exception as error:
            if 'record' in locals() and isinstance(record, dict):
                remember_failure(root_name, staged, metadata, record, error, receipt)
            else:
                # An unreadable sidecar cannot be repaired by retrying. Preserve
                # the staged bytes in quarantine and stop rescanning it forever.
                quarantine(root_name, staged, 'metadata_invalid')
                metadata.unlink(missing_ok=True)
                logging.error(json.dumps({'event': 'ftp_metadata_invalid', 'claim_token': metadata.stem}))
        finally:
            record = None
    now = time.monotonic()
    for account, home in homes:
        device_id = account.get('device_id')
        for path in incoming_files(home, account.get('purpose') == 'backup'):
            key = (str(path.parent), path.name)
            if account.get('purpose') == 'backup' and RESERVED.fullmatch(path.name):
                continue  # Reserved for the manual diagnostic receiver.
            if in_progress_name(path.name):
                continue  # Still transferring — never tracked/claimed by name alone.
            try:
                info = path.lstat()
            except FileNotFoundError:
                continue
            current = identity(info)
            previous = observed.get(key)
            if previous is None or previous[0] != current:
                observed[key] = (current, now)
                continue
            if now - previous[1] < stable_seconds or time.time_ns() - info.st_mtime_ns < stable_seconds * 1_000_000_000:
                continue
            observed.pop(key, None)
            if not safe_name(path.name):
                quarantine(root_name, path, 'invalid_name', device_id=device_id,
                           ftp_account_id=account.get('id'))
                continue
            try:
                claimed = claim(root_name, path, info, device_id, account.get('id'), account.get('purpose', 'backup'), account.get('account_uuid'))
            except FileNotFoundError:
                continue
            if claimed:
                try:
                    processor(root_name, storage_root, *claimed, receive, complete, fail, receipt)
                except Exception as error:
                    remember_failure(root_name, claimed[0], claimed[1], claimed[2], error, receipt)


def account_homes(root_name, root, accounts):
    sources = accounts if accounts is not None else [
        {'device_id': int(item.name), 'home_layout': 'legacy', 'home': str(item / 'incoming'), 'purpose': 'backup'}
        for item in root.iterdir() if item.name.isdecimal() and item.is_dir() and not item.is_symlink()]
    for account in sources:
        if not account.get('is_active', True):
            continue
        if account.get('purpose') == 'file_server' and not account.get('ready_for_receive', False):
            continue
        device_id = account.get('device_id')
        home = Path(account['home']) if accounts is not None else directory(root_name, device_id)
        if not home.is_relative_to(root) or home.is_symlink() or home.parent.is_symlink():
            continue
        if account.get('home_layout') == 'account' and (
            not re.fullmatch(r'[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}', str(account.get('account_uuid'))) or
            home != root / 'accounts' / account['account_uuid'] / 'incoming' or (root / 'accounts').is_symlink()):
            continue
        if account.get('home_layout') == 'legacy' and home != root / str(device_id) / 'incoming':
            continue
        if not home.is_dir():
            continue
        yield account, home


def scan(root_name, storage_root, stable_seconds, observed, expected, receive, complete, fail,
         accounts=None, receipt=None, workers=1, reprocess_requests=None, reprocess_ack=None):
    root = Path(root_name).resolve(strict=True)
    stage = stage_directory(root_name)
    stage_fd = os.open(stage, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        try:
            fcntl.flock(stage_fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            return
        if reprocess_requests and reprocess_ack:
            reprocess_quarantined(root_name, reprocess_requests, reprocess_ack)
        homes = list(account_homes(root_name, root, accounts))
        workers = min(2, max(1, workers))
        # Small batches amortize PHP bootstrap better on one transport.
        if workers > 1:
            count = sum(1 for metadata in stage.iterdir() if TOKEN.fullmatch(metadata.name))
            count += sum(1 for account, home in homes for path in incoming_files(home, account.get('purpose') == 'backup')
                         if not in_progress_name(path.name)
                         and not (account.get('purpose') == 'backup' and RESERVED.fullmatch(path.name)))
            parallel_sources = any(a.get('purpose') == 'file_server' for a, _ in homes) or len(homes) > 1
            if count < 256 or not parallel_sources:
                workers = 1
        if workers == 1:
            return _scan(root_name, storage_root, stable_seconds, observed, expected, receive,
                         complete, fail, accounts, receipt, homes, process)
        pending = {}
        errors = []
        with ThreadPoolExecutor(max_workers=workers) as pool:
            def drain(futures):
                for key, future in list(pending.items()):
                    if future in futures:
                        error = future.exception()
                        if error is not None:
                            errors.append(error)
                        del pending[key]

            def run(*arguments):
                try:
                    process(*arguments)
                except Exception as error:
                    remember_failure(arguments[0], arguments[2], arguments[3], arguments[4], error, arguments[8])

            def enqueue(*arguments):
                record = arguments[4]
                key = ('file_server', arguments[2].name) if record.get('purpose') == 'file_server' else ('backup', record['device_id'])
                if key in pending:
                    done, _ = wait([pending[key]])
                    drain(done)
                if len(pending) >= workers:
                    done, _ = wait(pending.values(), return_when=FIRST_COMPLETED)
                    drain(done)
                pending[key] = pool.submit(run, *arguments)

            _scan(root_name, storage_root, stable_seconds, observed, expected, receive,
                  complete, fail, accounts, receipt, homes, enqueue)
            if pending:
                done, _ = wait(pending.values())
                drain(done)
            if errors:
                raise errors[0]
    finally:
        os.close(stage_fd)
