"""Offline behavior checks for the standalone Huawei OLT reader."""

import importlib.util
import json
from pathlib import Path
import unittest


SCRIPT = Path(__file__).resolve().parents[1] / "scripts" / "read_olt.py"
spec = importlib.util.spec_from_file_location("read_olt", SCRIPT)
reader = importlib.util.module_from_spec(spec)
spec.loader.exec_module(reader)


class FakeChannel:
    closed = False

    def __init__(self, *chunks):
        self.chunks = [chunk.encode() for chunk in chunks]
        self.sent = []

    def recv_ready(self):
        return bool(self.chunks)

    def recv(self, _count):
        return self.chunks.pop(0)

    def exit_status_ready(self):
        return False

    def sendall(self, data):
        self.sent.append(data.decode().strip())

    def close(self):
        self.closed = True


class FakeClient:
    def __init__(self, channel):
        self.channel = channel
        self.connected = False
        self.closed = False

    def load_system_host_keys(self):
        pass

    def set_missing_host_key_policy(self, policy):
        self.policy = policy

    def connect(self, *_args, **_kwargs):
        self.connected = True

    def invoke_shell(self, **_kwargs):
        return self.channel

    def close(self):
        self.closed = True


class ReaderTests(unittest.TestCase):
    def test_display_without_interface_uses_config_view(self):
        channel = FakeChannel(
            "OLT#",
            "OLT#undo interactive\r\nOLT#",
            "OLT#undo smart\r\nOLT#",
            "OLT#scroll\r\nOLT#",
            "OLT#config\r\nOLT(config)#",
            "display version\r\nVERSION : MA5800V100R021C11\r\nOLT(config)#",
        )
        data = reader.read_commands(
            "192.0.2.10", "operator", "password", ["display version"],
            ssh_client_factory=lambda: FakeClient(channel),
        )
        self.assertEqual("VERSION : MA5800V100R021C11\n", data["results"][0]["output"])
        self.assertEqual(["undo interactive", "undo smart", "scroll", "config", "display version"],
                         channel.sent)

    def test_single_session_and_gpon_mode(self):
        channel = FakeChannel(
            "OLT>",
            "OLT>undo interactive\r\nOLT>",
            "OLT>undo smart\r\nOLT>",
            "OLT>scroll\r\nOLT>",
            "OLT>enable\r\nOLT#",
            "OLT#config\r\nOLT(config)#",
            "OLT(config)#interface gpon 0/1\r\nOLT(config-if-gpon-0/1)#",
            "display ont optical-info 0 1\r\nRX: -20 dBm\r\nOLT(config-if-gpon-0/1)#",
        )
        client = FakeClient(channel)
        data = reader.read_commands(
            "192.0.2.10", "operator", "password", ["display ont optical-info 0 1"],
            gpon="0/1", ssh_client_factory=lambda: client,
        )
        self.assertEqual("RX: -20 dBm\n", data["results"][0]["output"])
        self.assertEqual("gpon 0/1", data["interface"])
        self.assertEqual("interface gpon 0/1", channel.sent[-2])
        self.assertTrue(channel.closed and client.closed)

    def test_rejects_non_display_and_injected_commands_before_connecting(self):
        for command in ("reboot", "display board 0; reboot", "display board 0\nreboot"):
            with self.subTest(command=command):
                with self.assertRaises(ValueError):
                    reader.read_commands("192.0.2.10", "u", "p", [command])

    def test_cli_failure_is_not_returned_as_success(self):
        with self.assertRaises(RuntimeError):
            reader.checked_output("display alarm active", "% Incomplete command")
        with self.assertRaises(RuntimeError):
            reader.checked_output("display port ddm-info 0", "Failure: no optical module")
        with self.assertRaises(RuntimeError):
            reader.checked_output("display ont optical-info 0 1 0 0",
                                  "display ont optical-info 0 1 00\n ^\n % Too many parameters, the error locates at '^'")
        with self.assertRaises(RuntimeError):
            reader.checked_output("display ont info by-sn 0000000000000000",
                                  "The required ONT does not exist\n")
        self.assertEqual(
            {"items": []},
            reader.filter_output("display ont autofind all",
                                 "Failure: The automatically found ONTs do not exist\n"),
        )

    def test_filtered_json_keeps_known_fields_and_unparsed_table_lines(self):
        raw = {"host": "192.0.2.10", "gpon": None, "interface": None, "results": [
            {"command": "display version", "output": "VERSION : MA5800V100R021C11\nPATCH : SPH306\n"},
            {"command": "display cpu 0/8", "output": "CPU occupancy: 8%\n"},
            {"command": "display board 0", "output": "-----\nSlotID BoardName\n1 H901GPUF Normal\n-----\n"},
        ]}
        data = json.loads(json.dumps(reader.filtered_data(raw)))
        self.assertEqual({"version": "MA5800V100R021C11", "patch": "SPH306"},
                         data["results"][0]["data"])
        self.assertEqual({"cpu_percent": 8}, data["results"][1]["data"])
        self.assertEqual({"boards": [{"slot": 1, "board": "H901GPUF", "status": "Normal"}],
                          "count": 1}, data["results"][2]["data"])
        self.assertEqual({"lines": ["Unknown table"]},
                         reader.filter_output("display board 1", "-----\nUnknown table\n-----\n"))
        self.assertEqual({"memory_percent": 75},
                         reader.filter_output("display mem 0/7", "Memory occupancy: 75%\n"))
        self.assertEqual({"up_kbps": 0, "down_kbps": 12},
                         reader.filter_output("display ont traffic 0 7",
                                              "Up traffic (kbps) : 0\nDown traffic (kbps) : 12\n"))

    def test_ont_alerts_distinguish_current_from_historical_failure(self):
        online = reader.filter_output("display ont info 0 7",
            "Run state : online\nConfig state : normal\nMatch state : match\nLast down cause : dying-gasp\n")
        self.assertEqual("historical_power_loss", online["alerts"][0]["code"])
        self.assertEqual("info", online["alerts"][0]["severity"])
        self.assertEqual("display ont register-info <P> <ONT-ID>", online["alerts"][0]["next_command"])
        offline = reader.filter_output("display ont info 0 7",
            "Run state : offline\nConfig state : initial\nLast down cause : -\n")
        self.assertEqual("offline_unknown_cause", offline["alerts"][0]["code"])
        los = reader.filter_output("display ont info 0 7",
            "Run state : offline\nLast down cause : LOSi/LOBi\n")
        self.assertEqual("optical_loss", los["alerts"][0]["code"])
        sfi = reader.filter_output("display ont info 0 7",
            "Run state : offline\nLast down cause : SFi\n")
        self.assertEqual("signal_fail", sfi["alerts"][0]["code"])
        provisioning = reader.filter_output("display ont info 0 7",
            "Run state : online\nConfig state : failed\nMatch state : mismatch\nLast down cause : -\n")
        self.assertEqual({"config_not_normal", "profile_mismatch"},
                         {alert["code"] for alert in provisioning["alerts"]})

    def test_chassis_alarm_and_lacp_filtered_data(self):
        boards = reader.filter_output("display board 0",
            "SlotID BoardName Status\n1 H901GPUF Normal\n8 H902MPLA Active_normal\n")
        self.assertEqual(2, boards["count"])
        self.assertEqual("H902MPLA", boards["boards"][1]["board"])
        alarms = reader.filter_output("display alarm active all",
            "ALARM NAME : The dying-gasp of GPON ONTi (DGi) is generated\n"
            "ALARM NAME : The dying-gasp of GPON ONTi (DGi) is generated\n"
            "ALARM NAME : The distribute fiber is broken (LOSi/LOBi)\n")
        self.assertEqual(3, alarms["total"])
        self.assertEqual(2, alarms["alerts"][0]["count"])
        lacp = reader.filter_output("display lacp link-aggregation summary",
            "Agg Partner Select Standby\n"
            "1 32768 5413-102a-c5d0 2 2 YES NO 0 /8 /0 1\n")
        self.assertEqual({"id": 1, "selected": 2, "standby": 2}, lacp["groups"][0])
        self.assertEqual("info", lacp["alerts"][0]["severity"])
        no_link = reader.filter_output("display lacp link-aggregation summary",
            "1 32768 5413-102a-c5d0 0 2 NO NO 0 /8 /0 1\n")
        self.assertEqual("lacp_no_selected_members", no_link["alerts"][0]["code"])
        self.assertEqual("warning", no_link["alerts"][0]["severity"])

    def test_no_selected_lacp_full_read_path(self):
        channel = FakeChannel(
            "OLT#",
            "OLT#undo interactive\r\nOLT#",
            "OLT#undo smart\r\nOLT#",
            "OLT#scroll\r\nOLT#",
            "OLT#config\r\nOLT(config)#",
            "display lacp link-aggregation summary\r\n"
            "1 32768 5413-102a-c5d0 0 2 NO NO 0 /8 /0 1\r\nOLT(config)#",
        )
        raw = reader.read_commands(
            "192.0.2.10", "operator", "password",
            ["display lacp link-aggregation summary"],
            ssh_client_factory=lambda: FakeClient(channel),
        )
        filtered = reader.filtered_data(raw)["results"][0]["data"]
        self.assertEqual(0, filtered["groups"][0]["selected"])
        self.assertEqual("lacp_no_selected_members", filtered["alerts"][0]["code"])

    def test_profile_mismatch_full_read_path(self):
        channel = FakeChannel(
            "OLT#",
            "OLT#undo interactive\r\nOLT#",
            "OLT#undo smart\r\nOLT#",
            "OLT#scroll\r\nOLT#",
            "OLT#config\r\nOLT(config)#",
            "OLT(config)#interface gpon 0/1\r\nOLT(config-if-gpon-0/1)#",
            "display ont info 0 1\r\nRun state : online\r\nConfig state : failed\r\n"
            "Match state : mismatch\r\nOLT(config-if-gpon-0/1)#",
        )
        raw = reader.read_commands(
            "192.0.2.10", "operator", "password", ["display ont info 0 1"],
            gpon="0/1", ssh_client_factory=lambda: FakeClient(channel),
        )
        alerts = reader.filtered_data(raw)["results"][0]["data"]["alerts"]
        self.assertEqual({"config_not_normal", "profile_mismatch"},
                         {alert["code"] for alert in alerts})


if __name__ == "__main__":
    unittest.main()
