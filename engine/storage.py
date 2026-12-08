import os
import re
import stat
import tempfile
import hashlib
import codecs
from pathlib import Path

from a10_scp import MAX_ARCHIVE_BYTES
from drivers.mikrotik_ssh import BackupError, MAX_BYTES


def ftp_max_bytes():
    return max(1, min(1024 * 1024 * 1024, int(os.environ.get('BACKUP_FTP_MAX_BYTES', '1073741824'))))


def hash_received_file(path, expected_identity):
    """Verify a stable FTP file and hash it in bounded chunks."""
    path = Path(path)
    expected = tuple(expected_identity)
    try:
        before = path.lstat()
        actual = (before.st_dev, before.st_ino, before.st_size, before.st_mtime_ns,
                  before.st_nlink, before.st_mode)
        if (not stat.S_ISREG(before.st_mode) or before.st_nlink != 1 or
                actual[:len(expected)] != expected or not 0 < before.st_size < ftp_max_bytes()):
            raise BackupError('FTP_FILE_INVALID')
        fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW)
        try:
            if os.fstat(fd).st_ino != before.st_ino or os.fstat(fd).st_dev != before.st_dev:
                raise BackupError('FTP_FILE_INVALID')
            digest = hashlib.sha256()
            size = 0
            with os.fdopen(fd, 'rb', closefd=False) as handle:
                while chunk := handle.read(1024 * 1024):
                    digest.update(chunk)
                    size += len(chunk)
        finally:
            os.close(fd)
        after = path.lstat()
        if size != before.st_size or (after.st_dev, after.st_ino, after.st_size, after.st_mtime_ns,
                                     after.st_nlink, after.st_mode) != actual:
            raise BackupError('FTP_FILE_INVALID')
        return size, digest.hexdigest()
    except OSError:
        raise BackupError('FTP_FILE_INVALID') from None


def validate_received_file_integrity(path, expected_identity=None, limit=None):
    """Read one stable regular file without following links; return bytes and SHA256."""
    path = Path(path)
    limit = ftp_max_bytes() if limit is None else limit
    try:
        before = path.lstat()
        identity = lambda info: (info.st_dev, info.st_ino, info.st_size, info.st_mtime_ns,
                                 info.st_nlink, info.st_mode)
        if (not stat.S_ISREG(before.st_mode) or before.st_nlink != 1 or
                not 0 < before.st_size < limit or
                (expected_identity is not None and identity(before)[:len(expected_identity)] != tuple(expected_identity))):
            raise BackupError('FTP_FILE_INVALID')
        fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW)
        try:
            if identity(os.fstat(fd)) != identity(before):
                raise BackupError('FTP_FILE_INVALID')
            with os.fdopen(fd, 'rb', closefd=False) as handle:
                data = handle.read(limit + 1)
            if len(data) != before.st_size or identity(os.fstat(fd)) != identity(before) or identity(path.lstat()) != identity(before):
                raise BackupError('FTP_FILE_INVALID')
        finally:
            os.close(fd)
    except (OSError, ValueError):
        raise BackupError('FTP_FILE_INVALID') from None
    return data, hashlib.sha256(data).hexdigest()


def analyze_content(data, vendor, platform=None):
    """Informational only. Never use this result to decide whether to retain a file."""
    if vendor == 'huawei_olt' or (vendor == 'huawei' and platform == 'olt'):
        try:
            content = data.decode('utf-8')
        except UnicodeDecodeError:
            return {'status': 'unknown', 'message': 'binary_or_unknown_encoding'}
        markers = ('[!Software Version MA5800', '[Saving time:', '[global-config]', '<global-config>')
        if all(marker in content for marker in markers):
            return {'status': 'recognized' if re.search(r'(?mi)^\s*sysname\s+\S+', content) else 'warning',
                    'message': 'ma5800_config' if re.search(r'(?mi)^\s*sysname\s+\S+', content) else 'ma5800_without_sysname'}
    return {'status': 'unknown', 'message': 'unrecognized_format'}


def analyze_huawei_content_stream(path):
    """Run the same informational Huawei checks without loading the file at once."""
    markers = ('[!Software Version MA5800', '[Saving time:', '[global-config]', '<global-config>')
    found = set()
    sysname = False
    decoder = codecs.getincrementaldecoder('utf-8')()
    tail = ''
    line = ''
    try:
        with open(path, 'rb') as handle:
            while chunk := handle.read(1024 * 1024):
                text = decoder.decode(chunk)
                window = tail + text
                found.update(marker for marker in markers if marker in window)
                tail = window[-64:]
                lines = (line + text).splitlines(keepends=True)
                line = '' if not lines or lines[-1].endswith(('\n', '\r')) else lines.pop()
                if line and not sysname:
                    sysname = bool(re.match(r'(?i)^\s*sysname\s+\S+', line))
                line = line[-8192:]
                if not sysname:
                    sysname = any(re.match(r'(?i)^\s*sysname\s+\S+', item) for item in lines)
            decoder.decode(b'', final=True)
            if not sysname and line:
                sysname = bool(re.match(r'(?i)^\s*sysname\s+\S+', line))
    except UnicodeDecodeError:
        return {'status': 'unknown', 'message': 'binary_or_unknown_encoding'}
    if len(found) == len(markers):
        return {'status': 'recognized' if sysname else 'warning',
                'message': 'ma5800_config' if sysname else 'ma5800_without_sysname'}
    return {'status': 'unknown', 'message': 'unrecognized_format'}


def validate_ssh_command_output(data, vendor='mikrotik'):
    """Reject failed SSH command output, independently of vendor format recognition."""
    limit = MAX_BYTES
    if not data or len(data) > limit or b'\x00' in data:
        raise BackupError('ARTIFACT_INVALID')
    content = data.decode('utf-8', errors='replace')
    if re.search(r'(?im)^\s*(?:error:|%\s*(?:error|unrecognized|unknown)|authentication failed|backing up files is fail|unrecognized command|unknown command|incomplete command|<!doctype html\b|<html\b)', content) or re.search(r'(?i)(?:-{3,}\s*more\s*-{3,}|\bmore\s*:\s*|press\s+(?:any key|space))', content):
        raise BackupError('ARTIFACT_INVALID')


def validate(data, vendor='mikrotik'):
    """Compatibility alias for SSH command validation."""
    validate_ssh_command_output(data, vendor)


def store(root_name, relative, data, vendor='mikrotik', execution_id=None):
    limit = MAX_ARCHIVE_BYTES if vendor == 'a10' else (ftp_max_bytes() if vendor in ('ftp', 'huawei_olt') else MAX_BYTES)
    if not data or (len(data) >= limit if vendor in ('ftp', 'huawei_olt') else len(data) > limit):
        raise BackupError('ARTIFACT_INVALID')
    root = Path(root_name).resolve(strict=True)
    if root == Path('/'):
        raise BackupError('STORAGE_FAILED')
    target = root / relative
    if not target.resolve(strict=False).is_relative_to(root) or target.is_symlink():
        raise BackupError('STORAGE_FAILED')
    target.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
    if not target.parent.resolve(strict=True).is_relative_to(root):
        raise BackupError('STORAGE_FAILED')
    temporary = None
    try:
        with tempfile.NamedTemporaryFile(dir=target.parent, prefix='.partial-', delete=False) as file:
            temporary = Path(file.name)
            os.chmod(file.name, 0o600)
            file.write(data)
            file.flush()
            os.fsync(file.fileno())
        candidates = [target]
        if isinstance(execution_id, int) and execution_id > 0:
            candidates.append(target.with_name(f'{target.stem}-exec-{execution_id}{target.suffix}'))
        for candidate in candidates:
            try:
                # link(2) publishes exclusively. replace(2) could overwrite a concurrent upload.
                os.link(temporary, candidate, follow_symlinks=False)
            except FileExistsError:
                continue
            temporary.unlink()
            directory_fd = os.open(candidate.parent, os.O_RDONLY | os.O_DIRECTORY)
            try:
                os.fsync(directory_fd)
            finally:
                os.close(directory_fd)
            return str(candidate.relative_to(root))
        raise BackupError('STORAGE_FAILED')
    except OSError:
        raise BackupError('STORAGE_FAILED') from None
    finally:
        if temporary and temporary.exists():
            temporary.unlink()


def store_file(root_name, relative, source, expected_identity, execution_id=None):
    """Publish a received FTP file without holding its contents in memory."""
    source = Path(source)
    root = Path(root_name).resolve(strict=True)
    if root == Path('/'):
        raise BackupError('STORAGE_FAILED')
    target = root / relative
    if not target.resolve(strict=False).is_relative_to(root) or target.is_symlink():
        raise BackupError('STORAGE_FAILED')
    target.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
    if not target.parent.resolve(strict=True).is_relative_to(root):
        raise BackupError('STORAGE_FAILED')
    expected = tuple(expected_identity)
    temporary = None
    try:
        before = source.lstat()
        actual = (before.st_dev, before.st_ino, before.st_size, before.st_mtime_ns,
                  before.st_nlink, before.st_mode)
        if (not stat.S_ISREG(before.st_mode) or before.st_nlink != 1 or
                actual[:len(expected)] != expected or not 0 < before.st_size < ftp_max_bytes()):
            raise BackupError('FTP_FILE_INVALID')
        fd = os.open(source, os.O_RDONLY | os.O_NOFOLLOW)
        try:
            with os.fdopen(fd, 'rb', closefd=False) as input_file:
                if os.fstat(fd).st_ino != before.st_ino or os.fstat(fd).st_dev != before.st_dev:
                    raise BackupError('FTP_FILE_INVALID')
                with tempfile.NamedTemporaryFile(dir=target.parent, prefix='.partial-', delete=False) as output:
                    temporary = Path(output.name)
                    os.chmod(output.name, 0o600)
                    digest = hashlib.sha256()
                    copied = 0
                    while chunk := input_file.read(1024 * 1024):
                        output.write(chunk)
                        digest.update(chunk)
                        copied += len(chunk)
                    output.flush()
                    os.fsync(output.fileno())
        finally:
            os.close(fd)
        after = source.lstat()
        if copied != before.st_size or (after.st_dev, after.st_ino, after.st_size, after.st_mtime_ns,
                                        after.st_nlink, after.st_mode) != actual:
            raise BackupError('FTP_FILE_INVALID')
        candidates = [target]
        if isinstance(execution_id, int) and execution_id > 0:
            candidates.append(target.with_name(f'{target.stem}-exec-{execution_id}{target.suffix}'))
        for candidate in candidates:
            try:
                os.link(temporary, candidate, follow_symlinks=False)
            except FileExistsError:
                continue
            directory_fd = os.open(candidate.parent, os.O_RDONLY | os.O_DIRECTORY)
            try:
                os.fsync(directory_fd)
            finally:
                os.close(directory_fd)
            return str(candidate.relative_to(root)), digest.hexdigest(), copied
        raise BackupError('STORAGE_FAILED')
    except OSError:
        raise BackupError('STORAGE_FAILED') from None
    finally:
        if temporary and temporary.exists():
            temporary.unlink()
