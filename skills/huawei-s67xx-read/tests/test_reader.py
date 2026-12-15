import importlib.util
import pathlib
import unittest
from unittest.mock import MagicMock, patch


module_path = pathlib.Path(__file__).parents[1] / "scripts" / "read_switch.py"
spec = importlib.util.spec_from_file_location("read_switch", module_path)
reader = importlib.util.module_from_spec(spec)
spec.loader.exec_module(reader)


class ReaderTests(unittest.TestCase):
    def test_catalog_rejects_commands_and_invalid_parameters(self):
        self.assertEqual(reader.resolve_queries(["cpu"]), [("cpu", "display cpu-usage")])
        with self.assertRaises(reader.ReadError):
            reader.resolve_queries(["save"])
        with self.assertRaises(reader.ReadError):
            reader.resolve_queries(["interface"], interface="10GE1/0/1;save")
        with self.assertRaises(reader.ReadError):
            reader.resolve_queries(["vlan-id"], vlan=4095)
        self.assertEqual(reader.resolve_queries(["eth-trunk-id"], trunk=4)[0][1], "display eth-trunk 4")

    def test_real_resource_formats_are_structured(self):
        cpu = "CPU Usage Stat. Cycle: 60 (Second)\nCPU Usage            : 17% Max: 51%"
        memory = ("System Total Memory Is: 2134900736 bytes\n"
                  "Total Memory Used Is: 397169208 bytes\nMemory Using Percentage Is: 18%")
        self.assertEqual(reader.filter_output("cpu", cpu), {"cpu_percent": 17, "max_cpu_percent": 51})
        self.assertEqual(reader.filter_output("memory", memory)["used_percent"], 18)
        self.assertEqual(reader.filter_output("version", "VRP (S6730 V200R019C10SPC500)"),
                         {"version": "V200R019C10SPC500"})

    def test_read_to_prompt_rejects_pagination(self):
        channel = MagicMock()
        channel.recv_ready.return_value = True
        channel.recv.return_value = b"---- More ----"
        with self.assertRaisesRegex(reader.ReadError, "Paginação"):
            reader._read_prompt(channel, 1)

    def test_cli_rejection_is_reported_without_raw_output(self):
        channel = MagicMock()
        with patch.object(reader, "_read_prompt", return_value="display stack topology\nError: Unrecognized command\n<SWITCH>"):
            with self.assertRaisesRegex(reader.ReadError, "Comando rejeitado: display stack topology"):
                reader._run(channel, "display stack topology", 1)

    def test_read_commands_requires_known_host_before_network(self):
        with patch.object(reader.paramiko, "SSHClient") as client:
            with self.assertRaisesRegex(reader.ReadError, "known_hosts"):
                reader.read_commands("192.0.2.1", "reader", "secret", ["version"])
            client.assert_not_called()


if __name__ == "__main__":
    unittest.main()
