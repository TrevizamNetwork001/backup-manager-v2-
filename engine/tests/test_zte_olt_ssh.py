import sys
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import Mock, patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from drivers.zte_olt_ssh import ZteOltSshDriver, _read_to_prompt, _run, export_config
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


class ZteOltSshTests(unittest.TestCase):
    def test_driver_is_registered_for_zte_olts(self):
        driver = registry.resolve('ZTE', 'olt', 'ssh_pull')
        self.assertIsInstance(driver, ZteOltSshDriver)
        with patch('drivers.zte_olt_ssh.export_config', return_value=b'config\n!\n'):
            result = driver.backup(SimpleNamespace(), 'secret', lambda *_: None)
            self.assertTrue(result.success)

    def test_export_disables_paging_then_reads_configuration_without_end_marker(self):
        config = b'OLT-CENTRO#show running-config\r\nBuilding configuration...\r\n' + b'interface gpon-olt_1/1/1\r\n description lab\r\n!\r\n' * 3 + b'OLT-CENTRO#'
        channel = Channel(b'OLT-CENTRO#', b'OLT-CENTRO#terminal length 0\r\nOLT-CENTRO#', config)
        client = Mock()
        client.invoke_shell.return_value = channel
        context = SimpleNamespace(host='192.0.2.1', port=22, username='backup',
                                  ssh_host_key_algorithm='ssh-rsa', ssh_host_key_fingerprint='SHA256:example')
        with patch('drivers.zte_olt_ssh.paramiko.SSHClient', return_value=client):
            payload = export_config(context, 'secret', lambda *_: None)
        self.assertEqual([b'terminal length 0\n', b'show running-config\n'], channel.sent)
        self.assertTrue(payload.startswith(b'Building configuration...\n'))
        self.assertTrue(payload.endswith(b'!\n'))
        self.assertNotIn(b'OLT-CENTRO#', payload)

    def test_pager_is_advanced_and_removed_from_complete_output(self):
        channel = Channel(b'Building configuration...\r\nfirst line\r\n--More--',
                          b'\x08' * 8 + b'        ' + b'\x08' * 8 + b'\r\nsecond line\r\nZXAN#')
        output = _read_to_prompt(channel, 0.2)
        self.assertEqual([b' '], channel.sent)
        self.assertIn('second line', output)
        self.assertNotIn('--More--', output)

    def test_missing_final_prompt_is_rejected(self):
        with self.assertRaises(BackupError) as incomplete:
            _read_to_prompt(Channel(b'Building configuration...\r\ninterface gpon-olt_1/1/1'), 0.02)
        self.assertEqual('SSH_TIMEOUT', incomplete.exception.code)

    def test_split_pager_is_advanced_once(self):
        channel = Channel(b'Building configuration...\r\n--Mo', b're--', b'\r\nend\r\nZXAN#')
        self.assertIn('end', _read_to_prompt(channel, 0.2))
        self.assertEqual([b' '], channel.sent)

    def test_running_config_advances_when_pager_has_no_visible_marker(self):
        class PausedChannel(Channel):
            def __init__(self):
                super().__init__(b'ZXAN#show running-config\r\nBuilding configuration...\r\nfirst line\r\n')

            def sendall(self, value):
                super().sendall(value)
                if value == b' ':
                    self.chunks.append(b'second line\r\nZXAN#')

        channel = PausedChannel()
        with patch('drivers.zte_olt_ssh.IDLE_PAGE_ADVANCE_SECONDS', 0.01):
            output = _run(channel, 'show running-config', 0.2, advance_on_idle=True)
        self.assertEqual([b'show running-config\n', b' '], channel.sent)
        self.assertEqual('Building configuration...\nfirst line\nsecond line\n', output)


if __name__ == '__main__':
    unittest.main()
