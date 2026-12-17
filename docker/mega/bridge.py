"""Private, instance-local MEGAcmd bridge. Only a Unix socket is exposed."""

import fcntl
import hashlib
import http.server
import json
import os
import pty
import re
import select
import signal
import socketserver
import subprocess
import termios
import tempfile
import time
from pathlib import Path

SOCKET = '/run/mega/bridge.sock'
STAGE = Path('/data/mega-stage')
MAX_BODY = 4096
EMAIL = re.compile(r'\A[^\s@\x00-\x1f]+@[^\s@\x00-\x1f]+\Z')
EMAIL_IN_OUTPUT = re.compile(r'[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}')
REMOTE_PATH = re.compile(r'\A/[A-Za-z0-9][A-Za-z0-9._-]{0,79}(?:/[a-f0-9-]{36})?/[A-Za-z0-9][A-Za-z0-9._-]{0,79}(?:/[A-Za-z0-9][A-Za-z0-9._-]{0,180})*\Z')
LOCAL_NAME = re.compile(r'\A[A-Za-z0-9][A-Za-z0-9._-]{0,180}\Z')


class BridgeError(Exception):
    pass


def command(*args, timeout=120):
    try:
        result = subprocess.run(args, capture_output=True, timeout=timeout, check=False, env=os.environ.copy())
    except (OSError, subprocess.TimeoutExpired) as error:
        raise BridgeError('mega_unavailable') from error
    if result.returncode:
        raise BridgeError('mega_command_failed')
    return result.stdout.decode('utf-8', errors='replace')


def connected_email():
    try:
        output = command('mega-whoami', timeout=30).strip()
    except BridgeError:
        return None
    match = EMAIL_IN_OUTPUT.search(output) if output else None
    return match.group(0) if match else None


def login(email, password, mfa):
    if not isinstance(email, str) or not EMAIL.fullmatch(email) or len(email) > 254:
        raise BridgeError('invalid_email')
    if not isinstance(password, str) or not 1 <= len(password) <= 255 or any(c in password for c in '\r\n\x00'):
        raise BridgeError('invalid_password')
    if mfa and (not isinstance(mfa, str) or not re.fullmatch(r'\d{6}', mfa)):
        raise BridgeError('invalid_mfa')

    master, slave = pty.openpty()

    def set_controlling_terminal():
        os.setsid()
        fcntl.ioctl(slave, termios.TIOCSCTTY, 0)

    child = subprocess.Popen(
        ['mega-cmd'], stdin=slave, stdout=slave, stderr=slave,
        preexec_fn=set_controlling_terminal, env=os.environ.copy(),
    )
    os.close(slave)
    phase = 0
    buffer = b''
    deadline = time.monotonic() + 120
    try:
        while time.monotonic() < deadline:
            readable, _, _ = select.select([master], [], [], 1)
            if readable:
                try:
                    chunk = os.read(master, 4096)
                except OSError:
                    break
                if not chunk:
                    break
                buffer = (buffer + chunk)[-8192:]
            if phase == 0 and b'MEGA CMD>' in buffer:
                auth = f' --auth-code={mfa}' if mfa else ''
                os.write(master, f'login{auth} {email}\n'.encode())
                buffer = b''
                phase = 1
            elif phase == 1 and b'Password:' in buffer:
                os.write(master, password.encode() + b'\r')
                buffer = b''
                phase = 2
            elif phase == 2 and (b'Login complete' in buffer or b'Login failed' in buffer or b'ERR ' in buffer):
                break
    finally:
        child.terminate()
        try:
            child.wait(timeout=3)
        except subprocess.TimeoutExpired:
            child.kill()
            child.wait()
        os.close(master)
    if phase != 2:
        raise BridgeError('login_prompt_failed')
    if (connected_email() or '').casefold() != email.casefold():
        raise BridgeError('login_failed')
    return email


def remote_path(value):
    if not isinstance(value, str) or not REMOTE_PATH.fullmatch(value) or '/..' in value:
        raise BridgeError('invalid_remote_path')
    return value


def stage_path(name, must_exist):
    if not isinstance(name, str) or not LOCAL_NAME.fullmatch(name):
        raise BridgeError('invalid_local_name')
    path = STAGE / name
    if path.is_symlink() or (must_exist and (not path.is_file() or path.stat().st_nlink != 1)):
        raise BridgeError('invalid_local_file')
    return path


def verify_download(remote, expected_sha256, expected_size):
    if not isinstance(expected_sha256, str) or not re.fullmatch(r'[a-f0-9]{64}', expected_sha256):
        raise BridgeError('invalid_sha256')
    if not isinstance(expected_size, int) or expected_size < 1:
        raise BridgeError('invalid_size')
    with tempfile.TemporaryDirectory(prefix='verify-', dir=STAGE) as directory:
        command('mega-get', remote, directory, timeout=1800)
        downloaded = Path(directory) / remote.rsplit('/', 1)[-1]
        if not downloaded.is_file() or downloaded.is_symlink() or downloaded.stat().st_size != expected_size:
            raise BridgeError('verification_failed')
        digest = hashlib.sha256()
        with downloaded.open('rb') as source:
            for chunk in iter(lambda: source.read(1048576), b''):
                digest.update(chunk)
        if digest.hexdigest() != expected_sha256:
            raise BridgeError('verification_failed')


def ensure_remote_directory(remote):
    try:
        command('mega-ls', remote, timeout=60)
        return
    except BridgeError:
        pass
    try:
        command('mega-mkdir', '-p', remote, timeout=60)
    except BridgeError:
        # A parallel attempt can create the same directory first.
        command('mega-ls', remote, timeout=60)


def dispatch(request):
    action = request.get('action')
    if action == 'status':
        return {'email': connected_email()}
    if action == 'connect':
        return {'email': login(request.get('email'), request.get('password'), request.get('mfa'))}
    if action == 'disconnect':
        command('mega-logout', timeout=30)
        return {'email': None}
    if not connected_email():
        raise BridgeError('not_connected')
    if action == 'usage':
        return {'raw': command('mega-df', timeout=30)[:2048]}
    if action == 'upload':
        path = stage_path(request.get('local_name'), True)
        remote = remote_path(request.get('remote_path'))
        ensure_remote_directory(remote)
        remote_file = remote + '/' + path.name
        try:
            existing = command('mega-ls', remote_file, timeout=60).strip()
        except BridgeError:
            existing = ''
        if not existing:
            command('mega-put', str(path), remote, timeout=1800)
        verify_download(remote_file, request.get('sha256'), request.get('size'))
        return {'remote_path': remote_file, 'size': path.stat().st_size, 'verified': True}
    if action == 'download':
        remote = remote_path(request.get('remote_path'))
        name = request.get('local_name')
        target = stage_path(name, False)
        if target.exists():
            raise BridgeError('local_file_exists')
        with tempfile.TemporaryDirectory(prefix='restore-', dir=STAGE) as directory:
            command('mega-get', remote, directory, timeout=150)
            downloaded = Path(directory) / remote.rsplit('/', 1)[-1]
            if not downloaded.is_file() or downloaded.is_symlink():
                raise BridgeError('download_missing')
            if downloaded.stat().st_size != request.get('size'):
                raise BridgeError('verification_failed')
            digest = hashlib.sha256()
            with downloaded.open('rb') as source:
                for chunk in iter(lambda: source.read(1048576), b''):
                    digest.update(chunk)
            if digest.hexdigest() != request.get('sha256'):
                raise BridgeError('verification_failed')
            os.replace(downloaded, target)
            os.chmod(target, 0o640)
        return {'local_name': name, 'size': target.stat().st_size}
    if action == 'delete':
        remote = remote_path(request.get('remote_path'))
        command('mega-rm', '-f', remote, timeout=120)
        return {'deleted': True}
    raise BridgeError('invalid_action')


class Handler(http.server.BaseHTTPRequestHandler):
    def do_POST(self):
        try:
            length = int(self.headers.get('Content-Length', '0'))
            if not 1 <= length <= MAX_BODY:
                raise BridgeError('invalid_request_size')
            request = json.loads(self.rfile.read(length))
            if not isinstance(request, dict):
                raise BridgeError('invalid_request')
            result = {'ok': True, 'data': dispatch(request)}
            status = 200
        except (BridgeError, ValueError, UnicodeDecodeError) as error:
            result = {'ok': False, 'error': str(error) if isinstance(error, BridgeError) else 'invalid_request'}
            status = 400
        except Exception:
            result = {'ok': False, 'error': 'internal_error'}
            status = 500
        body = json.dumps(result).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, *_args):
        pass


class UnixServer(socketserver.UnixStreamServer, http.server.HTTPServer):
    pass


def stop_server(_signal, _frame):
    raise SystemExit(0)


if __name__ == '__main__':
    Path(SOCKET).parent.mkdir(parents=True, exist_ok=True)
    try:
        os.unlink(SOCKET)
    except FileNotFoundError:
        pass
    with UnixServer(SOCKET, Handler) as server:
        os.chmod(SOCKET, 0o660)
        signal.signal(signal.SIGTERM, stop_server)
        server.serve_forever()
