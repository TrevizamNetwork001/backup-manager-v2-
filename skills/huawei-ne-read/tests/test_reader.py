import importlib.util
import pathlib
import unittest
from unittest.mock import MagicMock, patch


module_path = pathlib.Path(__file__).parents[1] / "scripts" / "read_ne.py"
spec = importlib.util.spec_from_file_location("read_ne", module_path)
reader = importlib.util.module_from_spec(spec)
spec.loader.exec_module(reader)


class ReaderTests(unittest.TestCase):
    def test_catalog_accepts_only_fixed_read_queries(self):
        self.assertEqual(reader.resolve_queries(["cpu"]), [("cpu", "display cpu-usage")])
        for command in ("save", "reboot", "system-view", "display bgp peer;save"):
            with self.subTest(command=command), self.assertRaises(reader.ReadError):
                reader.resolve_queries([command])
        self.assertTrue(all(command.startswith("display ") for command in reader.COMMANDS.values()))

    def test_ne_resource_formats_are_structured(self):
        cpu = "System cpu use rate is : 38%\nFive seconds cpu use rate is : 31%"
        memory = ("System Total Memory Is: 7571344 Kbytes\n"
                  "Total Memory Used Is: 7323036 Kbytes\nMemory Using Percentage Is: 96%")
        self.assertEqual(reader.filter_output("cpu", cpu), {"cpu_percent": 38})
        self.assertEqual(reader.filter_output("memory", memory), {
            "total_bytes": 7571344 * 1024, "used_bytes": 7323036 * 1024, "used_percent": 96})
        self.assertEqual(reader.filter_output("version", "VRP V800R012C10SPC300"),
                         {"version": "V800R012C10SPC300"})

    def test_read_to_prompt_rejects_pagination(self):
        channel = MagicMock()
        channel.recv_ready.return_value = True
        channel.recv.return_value = b"---- More ----"
        with self.assertRaisesRegex(reader.ReadError, "Paginação"):
            reader._read_prompt(channel, 1)

    def test_cli_rejection_is_reported_without_raw_output(self):
        channel = MagicMock()
        with patch.object(reader, "_read_prompt", return_value="display arp\nError: Unrecognized command\n<NE>"):
            with self.assertRaisesRegex(reader.ReadError, "Comando rejeitado: display arp"):
                reader._run(channel, "display arp", 1)

    def test_read_commands_requires_known_host_before_network(self):
        with patch.object(reader.paramiko, "SSHClient") as client:
            with self.assertRaisesRegex(reader.ReadError, "known_hosts"):
                reader.read_commands("192.0.2.1", "reader", "secret", ["version"])
            client.assert_not_called()


if __name__ == "__main__":
    unittest.main()
