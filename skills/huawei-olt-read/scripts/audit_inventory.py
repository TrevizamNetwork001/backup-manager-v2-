#!/usr/bin/env python3
"""Audit every installed Huawei GPON board without exporting ONT identifiers."""

import argparse
import json
import os
import re
import sys

import paramiko

from read_olt import filter_output, olt_transport, read_to_prompt, run


BOARD = re.compile(r"^\s*(\d+)\s+(H\w+)\s+(Normal|Active_normal|Standby_normal|Fault|Offline)\b", re.I)
ONT = re.compile(
    r"^\s*(\d+)\s*/\s*(\d+)\s*/\s*(\d+)\s+(\d+)\s+[0-9a-f]{16}\s+\S+\s+"
    r"(\S+)\s+(\S+)\s+(\S+)\b", re.I
)


def audit(host, username, password, *, port=22, known_hosts=None, timeout=90):
    """Return counts and board health only; never include ONT SN, ID, MAC or IP."""
    if not all((host, username, password)):
        raise ValueError("OLT_HOST, OLT_USER e OLT_PASS são obrigatórios")
    client = paramiko.SSHClient()
    client.load_system_host_keys()
    if known_hosts:
        client.load_host_keys(known_hosts)
    client.set_missing_host_key_policy(paramiko.RejectPolicy())
    try:
        client.connect(host, port=int(port), username=username, password=password,
                       timeout=15, auth_timeout=15, banner_timeout=15,
                       look_for_keys=False, allow_agent=False,
                       transport_factory=olt_transport)
        channel = client.invoke_shell(width=256, height=512)
        try:
            initial = read_to_prompt(channel, 30)
            for setup in ("undo interactive", "undo smart", "scroll"):
                run(channel, setup, 30)
            if initial.rstrip().endswith(">"):
                run(channel, "enable", 30)
            run(channel, "config", 30)
            version = filter_output("display version", run(channel, "display version", timeout))
            chassis = run(channel, "display board 0", timeout)
            installed = []
            for line in chassis.splitlines():
                match = BOARD.match(line)
                if match and "GP" in match.group(2).upper():
                    installed.append({"slot": int(match.group(1)), "board": match.group(2),
                                      "status": match.group(3)})
            if not installed:
                raise RuntimeError("nenhuma placa GPON encontrada em display board 0")
            if len(installed) > 32:
                raise RuntimeError("mais de 32 placas GPON; revise o inventário antes de continuar")
            results = []
            for item in installed:
                slot = item["slot"]
                context = f"0/{slot}"
                entry = {**item, "onts": 0, "online": 0, "offline": 0,
                         "config_failed": 0, "mismatch": 0, "port_state_ok": False,
                         "pon_ports": 0, "pon_ports_online": 0,
                         "optical_modules_online": 0, "lasers_normal": 0}
                try:
                    detail = run(channel, f"display board {context}", timeout)
                    for line in detail.splitlines():
                        row = ONT.match(line)
                        if not row:
                            continue
                        entry["onts"] += 1
                        state, config, match = (part.lower() for part in row.groups()[4:7])
                        entry["online"] += state == "online"
                        entry["offline"] += state == "offline"
                        entry["config_failed"] += config == "failed"
                        entry["mismatch"] += match == "mismatch"
                    for label, command, key in (
                        ("cpu", f"display cpu {context}", "cpu_percent"),
                        ("memory", f"display mem {context}", "memory_percent"),
                        ("temperature", f"display temperature {context}", "temperature_c"),
                    ):
                        try:
                            entry[key] = filter_output(command, run(channel, command, timeout)).get(key)
                        except RuntimeError:
                            entry[key] = None
                    run(channel, f"interface gpon {context}", 30)
                    try:
                        port_state = run(channel, "display port state all", timeout)
                        for block in re.split(r"(?m)(?=^[ \t]*F/S/P\s+\d+/\d+/\d+)", port_state):
                            if not re.search(r"(?m)^[ \t]*F/S/P\s+\d+/\d+/\d+", block):
                                continue
                            entry["pon_ports"] += 1
                            state = re.search(r"(?im)^[ \t]*Port state\s+(\S+)", block)
                            module = re.search(r"(?im)^[ \t]*Optical Module status\s+(\S+)", block)
                            laser = re.search(r"(?im)^[ \t]*Laser state\s+(\S+)", block)
                            entry["pon_ports_online"] += bool(state and state.group(1).lower() == "online")
                            entry["optical_modules_online"] += bool(module and module.group(1).lower() == "online")
                            entry["lasers_normal"] += bool(laser and laser.group(1).lower() == "normal")
                        entry["port_state_ok"] = True
                    finally:
                        run(channel, "quit", 30)
                except Exception as exc:
                    entry["error_type"] = type(exc).__name__
                results.append(entry)
                print(f"GPON {context}: {entry['onts']} ONTs, mismatch={entry['mismatch']}",
                      file=sys.stderr, flush=True)
            return {"version": version, "board_count": len(results),
                    "totals": {key: sum(item[key] for item in results)
                               for key in ("onts", "online", "offline", "config_failed", "mismatch",
                                           "pon_ports", "pon_ports_online", "optical_modules_online",
                                           "lasers_normal")},
                    "boards": results}
        finally:
            channel.close()
    finally:
        client.close()


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--timeout", type=int, default=90)
    args = parser.parse_args(argv)
    if not 1 <= args.timeout <= 600:
        parser.error("timeout deve estar entre 1 e 600 segundos")
    try:
        result = audit(os.environ.get("OLT_HOST"), os.environ.get("OLT_USER"),
                       os.environ.get("OLT_PASS"), port=os.environ.get("OLT_PORT", "22"),
                       known_hosts=os.environ.get("OLT_KNOWN_HOSTS"), timeout=args.timeout)
        print(json.dumps(result, ensure_ascii=False))
        return 0
    except Exception as exc:
        print(f"Erro na auditoria: {type(exc).__name__}: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
