"""Read Huawei OLT current configuration through a verified SSH session."""

import errno
from ipaddress import ip_address
import logging
import re
import socket
import time

import paramiko

from driver_base import BACKUP, PROBE, BackupDriver
from drivers.huawei_olt_ssh_probe import probe_authentication
from drivers.mikrotik_ssh import MAX_BYTES, VerifiedHostKeyPolicy, _negotiation_failed
from errors import BackupError, is_retryable
from results import BackupResult


PROMPT = re.compile(r'(?m)^[A-Za-z0-9_.:-]{1,64}(?:\([^\r\n)]{1,64}\))?[>#][ \t]*\Z')
PASSWORD_PROMPT = re.compile(r'(?i)(?:^|\n)\s*password\s*:\s*\Z')
CLI_ERROR = re.compile(r'(?im)^\s*(?:%\s*(?:error|unknown|unrecognized)|error:|unknown command|unrecognized command|incomplete command)')
PAGER = re.compile(r'(?i)(?:-{2,}\s*more\s*-{2,}|press\s+(?:any key|space)|\bmore\s*:)')


def _read_to_prompt(channel, timeout):
    deadline = time.monotonic() + timeout
    idle_deadline = time.monotonic() + 30
    data = bytearray()
    previous_tail = b''
    while time.monotonic() < deadline and time.monotonic() < idle_deadline:
        if channel.recv_ready():
            chunk = channel.recv(min(65536, MAX_BYTES + 1 - len(data)))
            if not chunk:
                raise BackupError('EXPORT_FAILED')
            data.extend(chunk)
            idle_deadline = time.monotonic() + 30
            if len(data) > MAX_BYTES:
                raise BackupError('ARTIFACT_INVALID')
            recent = (previous_tail + chunk).decode('latin-1')
            recent = re.sub(r'\x1b\[[0-?]*[ -/]*[@-~]', '', recent).replace('\r', '')
            previous_tail = bytes(data[-64:])
            tail = recent[-1024:].rstrip('\n')
            if PAGER.search(recent):
                raise BackupError('EXPORT_FAILED')
            if PASSWORD_PROMPT.search(tail):
                raise BackupError('SSH_AUTH_FAILED')
            if PROMPT.search(tail):
                try:
                    output = data.decode('utf-8')
                except UnicodeDecodeError:
                    raise BackupError('ARTIFACT_INVALID') from None
                return re.sub(r'\x1b\[[0-?]*[ -/]*[@-~]', '', output).replace('\r', '').rstrip('\n')
        elif channel.closed or channel.exit_status_ready():
            raise BackupError('EXPORT_FAILED')
        else:
            time.sleep(0.05)
    raise BackupError('SSH_TIMEOUT')


def _run(channel, command, timeout=30):
    channel.sendall((command + '\n').encode('ascii'))
    output = _read_to_prompt(channel, timeout)
    lines = output.splitlines()
    while lines and not lines[0].strip():
        lines.pop(0)
    if lines and any(lines[0].strip().endswith(suffix + command) for suffix in ('>', '#')):
        lines.pop(0)
    if lines and PROMPT.fullmatch(lines[-1]):
        lines.pop()
    return '\n'.join(lines).strip() + '\n'


def export_config(context, secret, observe):
    try:
        ip_address(context.host)
        port = int(context.port)
        if not 1 <= port <= 65535 or not context.username:
            raise ValueError()
    except (ValueError, TypeError):
        raise BackupError('SSH_CONNECT_FAILED') from None
    if observe is None:
        raise BackupError('ENGINE_FAILED')

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(VerifiedHostKeyPolicy(
        context.ssh_host_key_algorithm, context.ssh_host_key_fingerprint, observe))
    try:
        client.connect(context.host, port=port, username=context.username, password=secret,
                       timeout=10, auth_timeout=10, banner_timeout=10,
                       look_for_keys=False, allow_agent=False)
        channel = client.invoke_shell(width=160, height=48)
        channel.settimeout(20)
        try:
            prompt = _read_to_prompt(channel, 30)
            for command in ('undo interactive', 'undo smart'):
                _run(channel, command)
            paging = _run(channel, 'scroll')
            if CLI_ERROR.search(paging):
                raise BackupError('EXPORT_FAILED')
            if prompt.rstrip().endswith('>'):
                channel.sendall(b'enable\n')
                enabled = _read_to_prompt(channel, 30)
                if not enabled.rstrip().endswith('#'):
                    raise BackupError('EXPORT_FAILED')
            output = _run(channel, 'display current-configuration', 300)
            output_size = len(output.encode('utf-8'))
            cli_error = bool(CLI_ERROR.search(output))
            if cli_error or output_size < 100:
                logging.warning('huawei_olt_ssh_rejected execution_id=%s reason=%s bytes=%s',
                                context.execution_id, 'cli_error' if cli_error else 'too_short', output_size)
                raise BackupError('ARTIFACT_INVALID')
            logging.info('huawei_olt_ssh_collected execution_id=%s bytes=%s', context.execution_id, output_size)
            return output.encode('utf-8')
        finally:
            channel.close()
    except paramiko.AuthenticationException:
        raise BackupError('SSH_AUTH_FAILED') from None
    except (socket.timeout, TimeoutError):
        raise BackupError('SSH_TIMEOUT') from None
    except paramiko.ssh_exception.NoValidConnectionsError as error:
        if error.errors and all(exc.errno == errno.ECONNREFUSED for exc in error.errors.values()):
            raise BackupError('SSH_CONNECTION_REFUSED') from None
        raise BackupError('SSH_CONNECT_FAILED') from None
    except ConnectionRefusedError:
        raise BackupError('SSH_CONNECTION_REFUSED') from None
    except paramiko.SSHException as error:
        raise BackupError('SSH_NEGOTIATION_FAILED' if _negotiation_failed(error)
                          else 'SSH_CONNECT_FAILED') from None
    except BackupError:
        raise
    except (OSError, EOFError):
        raise BackupError('SSH_CONNECT_FAILED') from None
    finally:
        client.close()


class HuaweiOltSshDriver(BackupDriver):
    name = 'huawei_olt_ssh'
    vendor = 'huawei'
    transport = 'ssh'
    capabilities = frozenset({PROBE, BACKUP})

    def probe(self, context):
        return probe_authentication(context)

    def backup(self, context, secret=None, observe=None, cancel_check=None):
        try:
            payload = export_config(context, secret, observe)
            return BackupResult(success=True, transport=self.transport, payload=payload,
                                size_bytes=len(payload), filename_hint='current-configuration.cfg')
        except BackupError as error:
            return BackupResult(success=False, code=error.code, transport=self.transport,
                                retryable=is_retryable(error.code))
