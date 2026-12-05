import sys
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import Mock, patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from drivers.huawei_olt_ssh import HuaweiOltSshDriver, _read_to_prompt, export_config
from errors import BackupError
from registry_setup import registry


class Channel:
    closed = False

    def __init__(self, *chunks):
        self.chunks = list(chunks)
        self.sent = []

    def recv_ready(self):
        return bool(self.chunks)

    def recv(self, count):
        return self.chunks.pop(0)

    def exit_status_ready(self):
        return False

    def sendall(self, value):
        self.sent.append(value)

    def settimeout(self, value):
        pass

    def close(self):
        pass


class HuaweiOltSshTests(unittest.TestCase):
    def test_driver_is_registered_for_huawei_olts(self):
        driver = registry.resolve('Huawei', 'olt', 'ssh_pull')
        self.assertIsInstance(driver, HuaweiOltSshDriver)
        with patch('drivers.huawei_olt_ssh.export_config', return_value=b'#\nsysname OLT\n'):
            self.assertTrue(driver.backup(SimpleNamespace(), 'secret', lambda *_: None).success)

    def test_export_uses_session_commands_and_returns_complete_configuration(self):
        config = b'OLT_002#display current-configuration\r\n' + b'#\r\nsysname OLT_002\r\ninterface gpon 0/1\r\n description lab\r\n' * 3 + b'OLT_002#'
        channel = Channel(b'OLT_002>',
                          b'OLT_002>undo interactive\r\nInteractive function is disabled\r\nOLT_002>',
                          b'OLT_002>undo smart\r\nInteractive function is disabled\r\nOLT_002>',
                          b'OLT_002>scroll\r\nOLT_002>',
                          b'OLT_002>enable\r\nOLT_002#', config)
        client = Mock()
        client.invoke_shell.return_value = channel
        context = SimpleNamespace(execution_id=1, host='192.0.2.1', port=22, username='backup',
                                  ssh_host_key_algorithm='ssh-rsa', ssh_host_key_fingerprint='SHA256:example')
        with patch('drivers.huawei_olt_ssh.paramiko.SSHClient', return_value=client):
            payload = export_config(context, 'secret', lambda *_: None)
        self.assertEqual([b'undo interactive\n', b'undo smart\n', b'scroll\n', b'enable\n',
                          b'display current-configuration\n'], channel.sent)
        self.assertTrue(payload.startswith(b'#\nsysname OLT_002\n'))
        self.assertNotIn(b'OLT_002#', payload)

    def test_pager_missing_prompt_and_enable_password_are_rejected(self):
        with self.assertRaises(BackupError) as paged:
            _read_to_prompt(Channel(b'#\r\n---- More ----'), 0.02)
        self.assertEqual('EXPORT_FAILED', paged.exception.code)
        with self.assertRaises(BackupError) as incomplete:
            _read_to_prompt(Channel(b'#\r\nsysname OLT_002'), 0.02)
        self.assertEqual('SSH_TIMEOUT', incomplete.exception.code)
        with self.assertRaises(BackupError) as password:
            _read_to_prompt(Channel(b'OLT_002>enable\r\nPassword:'), 0.02)
        self.assertEqual('SSH_AUTH_FAILED', password.exception.code)


if __name__ == '__main__':
    unittest.main()
