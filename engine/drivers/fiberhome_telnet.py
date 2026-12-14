"""Collect the saved configuration of FiberHome V104 OLTs over Telnet."""

import re
import socket
import time
from ipaddress import ip_address

from driver_base import BACKUP, PROBE, BackupDriver
from errors import BackupError
from results import BackupResult, ProbeResult


MAX_OUTPUT = 8 * 1024 * 1024
PROMPT = re.compile(r'(?m)(?:^|\n)Admin#\s*\Z')
CLI_ERROR = re.compile(r'(?im)^\s*(?:%\s*(?:command|error|invalid|unknown)|error:|failed\b)')
PAGER = re.compile(r'(?i)(?:-{2,}\s*more\s*-{2,}|press\s+(?:any key|space)|\bmore\s*:)')


def _text(data):
    value = data.decode('latin-1').replace('\r', '')
    value = re.sub(r'\x1b\[[0-?]*[ -/]*[@-~]', '', value)
    return value.replace('\x00', '')


class FiberHomeSession:
    def __init__(self, host, port, username, secret):
        try:
            ip_address(host)
            port = int(port)
            if not 1 <= port <= 65535 or not username or not secret or any(
                    char in username + secret for char in '\r\n\x00'):
                raise ValueError()
        except (TypeError, ValueError):
            raise BackupError('CREDENTIAL_INVALID') from None
        self.username = username
        self.secret = secret
        try:
            self.socket = socket.create_connection((host, port), timeout=10)
            self.socket.settimeout(0.25)
        except socket.timeout:
            raise BackupError('TELNET_TIMEOUT') from None
        except OSError:
            raise BackupError('TELNET_CONNECT_FAILED') from None

    def close(self):
        self.socket.close()

    def _read_until(self, pattern, seconds, cancel_check=None):
        deadline = time.monotonic() + seconds
        data = bytearray()
        while time.monotonic() < deadline:
            if cancel_check and cancel_check():
                raise BackupError('CANCELLED')
            try:
                chunk = self.socket.recv(65536)
            except socket.timeout:
                continue
            except OSError:
                raise BackupError('TELNET_CONNECT_FAILED') from None
            if not chunk:
                raise BackupError('TELNET_CONNECT_FAILED')
            data.extend(chunk)
            if len(data) > MAX_OUTPUT:
                raise BackupError('ARTIFACT_INVALID')
            rendered = _text(data)
            if pattern.search(rendered):
                return rendered
        raise BackupError('TELNET_TIMEOUT')

    def _send(self, command):
        try:
            self.socket.sendall((command + '\r\n').encode('latin-1'))
        except (OSError, UnicodeEncodeError):
            raise BackupError('TELNET_CONNECT_FAILED') from None

    def login(self, cancel_check=None):
        self._read_until(re.compile(r'(?i)(?:Login|Username|User)\s*:'), 15, cancel_check)
        self._send(self.username)
        self._read_until(re.compile(r'(?i)Password\s*:'), 10, cancel_check)
        self._send(self.secret)
        response = self._read_until(re.compile(r'User>|Admin#|(?i:authentication failed|login\s*:|password\s*:)'), 10, cancel_check)
        if 'Admin#' in response:
            return
        if 'User>' not in response:
            raise BackupError('TELNET_AUTH_FAILED')
        self._send('enable')
        self._read_until(re.compile(r'(?i)Password\s*:'), 10, cancel_check)
        self._send(self.secret)
        response = self._read_until(re.compile(r'Admin#|User>|(?i:authentication failed|password\s*:)'), 10, cancel_check)
        if 'Admin#' not in response:
            raise BackupError('TELNET_AUTH_FAILED')

    def command(self, value, prompt, timeout, cancel_check=None):
        self._send(value)
        response = self._read_until(prompt, timeout, cancel_check)
        lines = response.splitlines()
        if lines and lines[0].strip() == value:
            lines.pop(0)
        if lines and prompt.search(lines[-1]):
            lines.pop()
        return '\n'.join(lines).strip() + '\n'


class FiberHomeTelnetDriver(BackupDriver):
    name = 'fiberhome_olt_telnet'
    vendor = 'fiberhome'
    transport = 'telnet'
    capabilities = frozenset({PROBE, BACKUP})

    def probe(self, context):
        start = time.monotonic()
        session = FiberHomeSession(context.host, context.port, context.username,
                                   context.metadata['__secret'])
        try:
            session.login()
            return ProbeResult(success=True, latency_ms=round((time.monotonic() - start) * 1000, 1))
        finally:
            session.close()

    def backup(self, context, secret=None, observe=None, cancel_check=None):
        session = FiberHomeSession(context.host, context.port, context.username, secret)
        try:
            session.login(cancel_check)
            service_prompt = re.compile(r'(?m)(?:^|\n)Admin\\service#\s*\Z')
            session.command('cd service', service_prompt, 10, cancel_check)
            paging = session.command('terminal length 0', service_prompt, 10, cancel_check)
            if CLI_ERROR.search(paging):
                raise BackupError('FIBERHOME_PROMPT_FAILED')
            session.command('cd ..', PROMPT, 10, cancel_check)
            payload = session.command('show startup-config', PROMPT, 120, cancel_check)
            if (CLI_ERROR.search(payload) or PAGER.search(payload) or len(payload) < 256
                    or len(re.findall(r'(?m)^set\s+', payload)) < 2):
                raise BackupError('FIBERHOME_EXPORT_FAILED')
            encoded = payload.encode('utf-8')
            return BackupResult(success=True, transport='telnet', payload=encoded,
                                size_bytes=len(encoded), filename_hint='startup-config.cfg')
        finally:
            session.close()

    def trigger_ftp(self, context, telnet_secret, ftp_secret, ftp_host, ftp_username,
                    ftp_filename, cancel_check=None):
        if (not isinstance(ftp_host, str) or not isinstance(ftp_username, str) or
                not isinstance(ftp_secret, str) or not isinstance(ftp_filename, str) or
                not re.fullmatch(r'[A-Za-z0-9_-]{3,32}', ftp_username) or
                not re.fullmatch(r'[A-Za-z0-9]{12,40}', ftp_secret) or
                not re.fullmatch(r'bm-exec-[1-9][0-9]*\.cfg', ftp_filename)):
            raise BackupError('FTP_ACCOUNT_UNAVAILABLE')
        try:
            if ip_address(ftp_host).version != 4:
                raise ValueError()
        except ValueError:
            raise BackupError('FTP_ACCOUNT_UNAVAILABLE') from None
        session = FiberHomeSession(context.host, context.port, context.username, telnet_secret)
        try:
            session.login(cancel_check)
            command = f'upload ftp config {ftp_host} {ftp_username} {ftp_secret} {ftp_filename}'
            response = session.command(command, PROMPT, 120, cancel_check)
            if CLI_ERROR.search(response) or re.search(r'(?im)^\s*(?:failed|failure|error)\b', response):
                raise BackupError('FTP_TRIGGER_FAILED')
            return BackupResult(success=True, transport='ftp', filename_hint=ftp_filename)
        finally:
            session.close()

    def validate_ftp_file(self, path):
        try:
            data = path.read_bytes()
        except OSError:
            raise BackupError('FTP_FILE_INVALID') from None
        if len(data) < 256 or len(data) > MAX_OUTPUT or b'\x00' in data:
            raise BackupError('FTP_FILE_INVALID')
        content = data.decode('latin-1')
        if CLI_ERROR.search(content) or len(re.findall(r'(?m)^set\s+', content)) < 2:
            raise BackupError('FTP_FILE_INVALID')
