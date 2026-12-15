import importlib.util
import pathlib
import unittest
from unittest.mock import MagicMock, patch

spec = importlib.util.spec_from_file_location('read_mikrotik', pathlib.Path(__file__).parents[1] / 'scripts' / 'read_mikrotik.py')
reader = importlib.util.module_from_spec(spec)
spec.loader.exec_module(reader)


class ReaderTests(unittest.TestCase):
    def test_version_routing_and_rejection(self):
        self.assertEqual(reader._commands(['bgp', 'ospf'], '6.45.7')[0][0], 'bgp6')
        self.assertEqual(reader._commands(['bgp', 'ospf'], '7.23.8')[0][0], 'bgp7-sessions')
        with self.assertRaises(reader.ReadError):
            reader._commands(['bgp7-sessions'], '6.45.7')
        with self.assertRaises(reader.ReadError):
            reader._commands(['ospfv3-instance-count'], '6.45.7')
        with self.assertRaises(reader.ReadError):
            reader._commands(['reset'], '7.23.8')
        with self.assertRaises(reader.ReadError):
            reader._commands(['bonding-monitor-0'], '6.45.7')
        with self.assertRaises(reader.ReadError):
            reader._commands(['bonding-monitor-0'], '6.47.10')
        self.assertEqual(reader._commands(['bonding-monitor-0'], '6.48.1')[0][0], 'bonding-monitor-0')
        self.assertEqual(reader._commands(['bonding-monitor-0'], '6.49.23')[0][0], 'bonding-monitor-0')

    def test_health_formats_and_count(self):
        self.assertEqual(reader._parse('temperature: 20C\n psu1-state: ok', 'health')['psu1-state'], 'ok')
        v7 = 'Columns: NAME, VALUE, TYPE\n# NAME VALUE TYPE\n0  temperature      38     C\n1  fan1-speed       4689   RPM'
        self.assertEqual(reader._parse(v7, 'health')['temperature'], '38C')
        self.assertEqual(reader._parse('19', 'interface-count'), {'count': 19})

    def test_system_calculates_memory_usage_from_resource_values(self):
        parsed = reader._parse('cpu-load: 7%\nfree-memory: 1.0GiB\ntotal-memory: 4.0GiB', 'system')
        self.assertEqual(parsed['cpu-load'], '7%')
        self.assertEqual(parsed['memory-used-percent'], 75.0)

    def test_bonding_monitor_multiline_ports(self):
        output = ('mode: 802.3ad\nactive-ports: sfp1\n               sfp2\n'
                  'inactive-ports:\nlacp-partner-system-id: 00:00:00:00:00:00')
        parsed = reader._parse(output, 'bonding-monitor-0')
        self.assertEqual(parsed['active-ports'], 'sfp1,sfp2')
        self.assertEqual(parsed['inactive-ports'], '')
        self.assertEqual(parsed['mode'], '802.3ad')

    def test_ssh_host_key_mismatch_closes_client(self):
        client = MagicMock()
        client.connect.side_effect = reader.paramiko.BadHostKeyException('host', MagicMock(), MagicMock())
        with patch.object(reader.paramiko, 'SSHClient', return_value=client):
            with self.assertRaisesRegex(reader.ReadError, 'Chave SSH.*diverge'):
                reader._client('192.0.2.1', 22, 'reader', 'secret', '/tmp/known_hosts')
        client.load_host_keys.assert_called_once_with('/tmp/known_hosts')
        self.assertIsInstance(client.set_missing_host_key_policy.call_args.args[0], reader.paramiko.RejectPolicy)
        client.close.assert_called_once()

    def test_rejected_command_with_zero_exit_is_reported(self):
        channel = MagicMock()
        channel.recv_ready.side_effect = [True, False]
        channel.recv.return_value = b'bad command name test'
        channel.recv_stderr_ready.return_value = False
        channel.exit_status_ready.return_value = True
        channel.recv_exit_status.return_value = 0
        client = MagicMock()
        client.get_transport.return_value.open_session.return_value = channel
        with self.assertRaisesRegex(reader.ReadError, 'Comando rejeitado'):
            reader._run(client, '/test', 2)
        channel.close.assert_called_once()

    def test_timeout_and_output_limit_close_channel(self):
        channel = MagicMock()
        channel.recv_ready.return_value = False
        channel.recv_stderr_ready.return_value = False
        channel.exit_status_ready.return_value = False
        client = MagicMock()
        client.get_transport.return_value.open_session.return_value = channel
        with patch.object(reader.time, 'monotonic', side_effect=[0, 2]):
            with self.assertRaisesRegex(reader.ReadError, 'Tempo esgotado'):
                reader._run(client, '/test', 1)
        channel.close.assert_called_once()

        channel = MagicMock()
        channel.recv_ready.return_value = True
        channel.recv.return_value = b'x' * (reader.MAX_OUTPUT + 1)
        channel.recv_stderr_ready.return_value = False
        client.get_transport.return_value.open_session.return_value = channel
        with self.assertRaisesRegex(reader.ReadError, 'Saída excede'):
            reader._run(client, '/test', 2)
        channel.close.assert_called_once()


if __name__ == '__main__':
    unittest.main()
