import socket
import unittest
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


if __name__ == '__main__':
    unittest.main()
