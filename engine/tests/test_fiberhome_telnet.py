import socket
import os
import backup_engine
import unittest
import tempfile
from pathlib import Path
from collections import deque
from unittest.mock import patch

from contexts import BackupContext, ProbeContext
from drivers.fiberhome_telnet import FiberHomeTelnetDriver
from errors import BackupError


class FakeSocket:
    def __init__(self, responses):
        self.responses = deque(responses)
        self.sent = []
        self.closed = False

    def settimeout(self, value):
        pass

    def recv(self, size):
        if not self.responses:
            raise socket.timeout()
        return self.responses.popleft()

    def sendall(self, data):
        self.sent.append(data)

    def close(self):
        self.closed = True


def responses(config):
    return [
        b'Login: ', b'Password: ', b'User> ', b'Password: ', b'Admin# ',
        b'cd service\r\nAdmin\\service# ',
        b'terminal length 0\r\nAdmin\\service# ',
        b'cd ..\r\nAdmin# ',
        b'show startup-config\r\n' + config + b'\r\nAdmin# ',
    ]


class FiberHomeTelnetTest(unittest.TestCase):
    def setUp(self):
        self.context = BackupContext(
            execution_id=1, device_id=2, host='192.0.2.20', port=7624,
            username='test-user', vendor='fiberhome', platform='olt',
            method='telnet_pull',
        )

    def test_collects_complete_saved_config_without_cli_echo(self):
        config = b'!WOS system config file\n' + b'set card_auth slot 11 type gcob\n' * 12
        fake = FakeSocket(responses(config))
        with patch('drivers.fiberhome_telnet.socket.create_connection', return_value=fake):
            result = FiberHomeTelnetDriver().backup(self.context, secret='test-secret')
        self.assertTrue(result.success)
        self.assertTrue(result.payload.startswith(b'!WOS system config file\n'))
        self.assertNotIn(b'show startup-config', result.payload)
        self.assertNotIn(b'Admin#', result.payload)
        self.assertEqual(b'terminal length 0\r\n', fake.sent[5])
        self.assertTrue(fake.closed)

    def test_rejects_incomplete_command_instead_of_storing_it(self):
        fake = FakeSocket(responses(b'% Command incomplete.'))
        with patch('drivers.fiberhome_telnet.socket.create_connection', return_value=fake):
            with self.assertRaises(BackupError) as raised:
                FiberHomeTelnetDriver().backup(self.context, secret='test-secret')
        self.assertEqual('FIBERHOME_EXPORT_FAILED', raised.exception.code)
        self.assertTrue(fake.closed)

    def test_probe_validates_login_and_enable_without_export(self):
        fake = FakeSocket(responses(b'')[:5])
        context = ProbeContext(device_id=2, host='192.0.2.20', port=7624,
                               username='test-user', vendor='fiberhome', platform='olt',
                               metadata={'__secret': 'test-secret'})
        with patch('drivers.fiberhome_telnet.socket.create_connection', return_value=fake):
            result = FiberHomeTelnetDriver().probe(context)
        self.assertTrue(result.success)
        self.assertEqual([b'test-user\r\n', b'test-secret\r\n', b'enable\r\n',
                          b'test-secret\r\n'], fake.sent)

    def test_rejected_enable_password_reports_authentication_failure(self):
        fake = FakeSocket([b'Login: ', b'Password: ', b'User> ', b'Password: ', b'Password: '])
        context = ProbeContext(device_id=2, host='192.0.2.20', port=7624,
                               username='test-user', vendor='fiberhome', platform='olt',
                               metadata={'__secret': 'wrong-secret'})
        with patch('drivers.fiberhome_telnet.socket.create_connection', return_value=fake):
            with self.assertRaises(BackupError) as raised:
                FiberHomeTelnetDriver().probe(context)
        self.assertEqual('TELNET_AUTH_FAILED', raised.exception.code)

    def test_ftp_trigger_uses_unique_filename_and_rejects_failed_upload(self):
        command = (b'upload ftp config 192.0.2.10 oltuser Password1234 bm-exec-7.cfg\r\n')
        context = self.context
        for reply, expected_error in [(b'Trying upload file to ftp server\r\nSuccess.\r\nAdmin# ', None),
                                      (b'Trying upload file to ftp server\r\nFailed.\r\nAdmin# ', 'FTP_TRIGGER_FAILED')]:
            with self.subTest(reply=reply):
                fake = FakeSocket(responses(b'')[:5] + [command + reply])
                with patch('drivers.fiberhome_telnet.socket.create_connection', return_value=fake):
                    if expected_error:
                        with self.assertRaises(BackupError) as raised:
                            FiberHomeTelnetDriver().trigger_ftp(context, 'test-secret', 'Password1234',
                                                                '192.0.2.10', 'oltuser', 'bm-exec-7.cfg')
                        self.assertEqual(expected_error, raised.exception.code)
                    else:
                        result = FiberHomeTelnetDriver().trigger_ftp(context, 'test-secret', 'Password1234',
                                                                    '192.0.2.10', 'oltuser', 'bm-exec-7.cfg')
                        self.assertTrue(result.success)
                self.assertEqual(command, fake.sent[-1])
                self.assertTrue(fake.closed)

    def test_ftp_trigger_rejects_unsafe_arguments_before_login(self):
        with patch('drivers.fiberhome_telnet.socket.create_connection') as connect:
            with self.assertRaises(BackupError) as raised:
                FiberHomeTelnetDriver().trigger_ftp(self.context, 'test-secret', 'unsafe?password',
                                                    '192.0.2.10', 'oltuser', 'bm-exec-7.cfg')
        self.assertEqual('FTP_ACCOUNT_UNAVAILABLE', raised.exception.code)
        connect.assert_not_called()

    def test_engine_marks_hybrid_backup_complete_only_after_ftp_receive(self):
        job = {'id': 7, 'device_id': 2, 'policy_id': 3, 'host': '192.0.2.20',
               'port': 7624, 'username': 'operator', 'vendor': 'FiberHome', 'platform': 'olt',
               'method': 'telnet_pull', 'fiberhome_transfer': 'ftp', 'artifact_mode': 'config',
               'eligible': True, 'ftp_account_available': True, 'ftp_host': '192.0.2.10',
               'ftp_username': 'oltuser', 'ftp_home': '/data/ftp/accounts/test/incoming',
               'ftp_filename': 'bm-exec-7.cfg', 'relative_path': 'FiberHome/backup.cfg'}
        driver = FiberHomeTelnetDriver()

        def received(*args, **kwargs):
            self.assertFalse(any(call.args[0] == 'engine:complete' for call in commands.call_args_list))
            args[7](job['relative_path'])

        with patch.object(backup_engine.registry, 'resolve', return_value=driver), \
             patch.object(backup_engine, 'secret_for', side_effect=['telnet-secret', 'ftp-secret']) as secrets, \
             patch.object(backup_engine, 'command') as commands, \
             patch.object(backup_engine, 'receive_ftp', side_effect=received) as receiver, \
             patch.object(driver, 'trigger_ftp') as trigger, \
             patch.object(backup_engine.os.path, 'exists', return_value=False), \
             patch.dict(os.environ, {'BACKUP_FTP_ROOT': '/data/ftp', 'BACKUP_STORAGE_ROOT': '/data/backups'}):
            backup_engine.execute(job)
        self.assertEqual(2, secrets.call_count)
        self.assertEqual('engine:ftp-secret', secrets.call_args_list[1].args[1])
        trigger.assert_called_once()
        receiver.assert_called_once()
        self.assertEqual(1, sum(call.args[0] == 'engine:complete' for call in commands.call_args_list))

    def test_ftp_file_validation_rejects_incomplete_payload(self):
        with tempfile.TemporaryDirectory() as root:
            path = Path(root) / 'backup.cfg'
            path.write_bytes(b'set card_auth slot 11 type gcob\n' * 12)
            FiberHomeTelnetDriver().validate_ftp_file(path)
            path.write_bytes(b'Failed upload\n')
            with self.assertRaises(BackupError) as raised:
                FiberHomeTelnetDriver().validate_ftp_file(path)
            self.assertEqual('FTP_FILE_INVALID', raised.exception.code)


if __name__ == '__main__':
    unittest.main()
