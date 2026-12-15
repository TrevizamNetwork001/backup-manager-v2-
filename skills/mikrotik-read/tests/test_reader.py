import importlib.util
import pathlib
import unittest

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
            reader._commands(['reset'], '7.23.8')

    def test_health_formats_and_count(self):
        self.assertEqual(reader._parse('temperature: 20C\n psu1-state: ok', 'health')['psu1-state'], 'ok')
        v7 = 'Columns: NAME, VALUE, TYPE\n# NAME VALUE TYPE\n0  temperature      38     C\n1  fan1-speed       4689   RPM'
        self.assertEqual(reader._parse(v7, 'health')['temperature'], '38C')
        self.assertEqual(reader._parse('19', 'interface-count'), {'count': 19})


if __name__ == '__main__':
    unittest.main()
