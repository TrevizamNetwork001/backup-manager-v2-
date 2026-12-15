#!/usr/bin/env python3
"""Read Huawei MA5600/MA5800 display commands over one verified SSH session."""

import argparse
import json
import os
import re
import sys
import time

import paramiko


DISPLAY = re.compile(r"display [A-Za-z0-9_./: -]+\Z", re.IGNORECASE)
GPON = re.compile(r"\d+/\d+\Z")
INTERFACE = re.compile(r"(?:gpon|mpu|mcu|scu|giu) \d+/\d+\Z", re.IGNORECASE)
PROMPT = re.compile(r"(?m)^[A-Za-z0-9_.:-]{1,64}(?:\([^\r\n)]{1,64}\))?[>#][ \t]*\Z")
CLI_ERROR = re.compile(
    r"(?im)^\s*(?:%\s*(?:error|unknown|unrecognized|incomplete|parameter|failure|invalid|too many)\b|"
    r"(?:error|failure):|(?:unknown command|unrecognized command|incomplete command|parameter error|"
    r"the required ONT does not exist)\b)"
)
PAGER = re.compile(r"(?i)-{2,}\s*more\b|press\s+(?:any key|space)\b")
ANSI = re.compile(r"\x1b\[[0-?]*[ -/]*[@-~]")
MAX_BYTES = 8 * 1024 * 1024
RULE = re.compile(r"^[-=\s]{5,}$")


def olt_transport(sock, **kwargs):
    """Keep the engine's narrow ssh-rsa compatibility for older MA56xx OLTs."""
    transport = paramiko.Transport(sock, **kwargs)
    options = transport.get_security_options()
    if "ssh-rsa" not in options.key_types:
        options.key_types = tuple(options.key_types) + ("ssh-rsa",)
    return transport


def checked_command(command):
    if not DISPLAY.fullmatch(command) or command != command.strip():
        raise ValueError(f"comando de leitura inválido: {command!r}")
    return command


def checked_output(command, output):
    if PAGER.search(output):
        raise RuntimeError(f"paginação ativa durante: {command}")
    if (command.lower().startswith("display ont autofind") and
            re.search(r"(?i)^\s*Failure:\s*The automatically found ONTs do not exist\s*$", output, re.M)):
        return output
    if CLI_ERROR.search(output):
        raise RuntimeError(f"a OLT rejeitou: {command}: {output.strip()[:300]}")
    return output


def read_to_prompt(channel, timeout):
    deadline = time.monotonic() + timeout
    idle_deadline = time.monotonic() + min(timeout, 30)
    data = bytearray()
    while time.monotonic() < deadline and time.monotonic() < idle_deadline:
        if channel.recv_ready():
            chunk = channel.recv(min(65536, MAX_BYTES + 1 - len(data)))
            if not chunk:
                raise RuntimeError("a OLT fechou a sessão")
            data.extend(chunk)
            if len(data) > MAX_BYTES:
                raise RuntimeError("resposta maior que 8 MiB")
            idle_deadline = time.monotonic() + min(timeout, 30)
            tail = ANSI.sub("", data[-2048:].decode("latin-1")).replace("\r", "").rstrip("\n")
            if PAGER.search(tail):
                raise RuntimeError("paginação ativa na OLT")
            if re.search(r"(?i)(?:^|\n)\s*password\s*:\s*\Z", tail):
                raise RuntimeError("a OLT pediu uma senha adicional")
            if PROMPT.search(tail):
                return ANSI.sub("", data.decode("utf-8", errors="replace")).replace("\r", "")
        elif channel.closed or channel.exit_status_ready():
            raise RuntimeError("a OLT fechou a sessão antes de devolver o prompt")
        else:
            time.sleep(0.05)
    raise TimeoutError("a OLT não devolveu o prompt no prazo")


def run(channel, command, timeout):
    channel.sendall((command + "\n").encode("ascii"))
    raw = read_to_prompt(channel, timeout)
    lines = raw.splitlines()
    while lines and not lines[0].strip():
        lines.pop(0)
    if lines and (lines[0].strip() == command or
                  re.search(r"[>#]" + re.escape(command) + r"\s*\Z", lines[0].strip())):
        lines.pop(0)
    if lines and PROMPT.fullmatch(lines[-1]):
        lines.pop()
    return checked_output(command, "\n".join(lines).strip() + "\n")


def filter_output(command, output):
    """Extract stable fields; keep useful lines for firmware-specific tables."""
    lower = command.lower()
    if lower == "display board 0":
        boards = []
        for line in output.splitlines():
            match = re.match(r"^\s*(\d+)\s+(H\w+)\s+(Normal|Active_normal|Standby_normal|Fault|Offline)\b", line, re.I)
            if match:
                boards.append({"slot": int(match.group(1)), "board": match.group(2),
                               "status": match.group(3)})
        if boards:
            return {"boards": boards, "count": len(boards)}
    if lower == "display alarm active all":
        names = re.findall(r"(?im)^\s*ALARM NAME\s*:\s*(.+?)\s*$", output)
        counts = {}
        for name in names:
            counts[name] = counts.get(name, 0) + 1
        alerts = []
        for name, count in counts.items():
            kind = name.lower()
            if "dying-gasp" in kind:
                code = "ont_power_events"
            elif "losi" in kind or "lobi" in kind or "distribute fiber is broken" in kind:
                code = "ont_optical_events"
            elif "feeder fiber" in kind or "ethernet optical port" in kind:
                code = "fiber_or_uplink_alarm"
            elif "configuration recovery fails" in kind:
                code = "ont_config_recovery_alarm"
            else:
                continue
            alerts.append({"code": code, "severity": "warning", "count": count,
                           "message": "Registros ativos desta categoria; confira parâmetros e estado atual antes de atribuir a causa a um cliente."})
        return {"total": len(names), "categories": [
            {"name": name, "count": count} for name, count in counts.items()], "alerts": alerts}
    if lower == "display lacp link-aggregation summary":
        groups = []
        alerts = []
        for line in output.splitlines():
            match = re.match(r"^\s*(\d+)\s+\d+\s+[0-9a-f]+(?:-[0-9a-f]+)+\s+(\d+)\s+(\d+)\s+", line, re.I)
            if not match:
                continue
            group = {"id": int(match.group(1)), "selected": int(match.group(2)),
                     "standby": int(match.group(3))}
            groups.append(group)
            if group["selected"] == 0:
                alerts.append({"code": "lacp_no_selected_members", "severity": "warning",
                               "group": group["id"], "message": "Grupo sem membros SELECTED; confira portas e par LACP."})
            elif group["standby"]:
                alerts.append({"code": "lacp_standby_members", "severity": "info",
                               "group": group["id"], "message": "Há membros STANDBY; confira estado físico e par LACP antes de classificar como falha."})
        return {"groups": groups, "alerts": alerts}
    if lower == "display version":
        version = re.search(r"(?im)^\s*VERSION\s*:\s*(\S+)", output)
        patch = re.search(r"(?im)^\s*PATCH\s*:\s*(\S+)", output)
        if version:
            return {"version": version.group(1), "patch": patch.group(1) if patch else None}
    if lower == "display sysuptime":
        uptime = re.search(r"(?im)^\s*System up time\s*:\s*(.+)$", output)
        if uptime:
            return {"uptime": uptime.group(1).strip()}
    if re.fullmatch(r"display cpu \d+/\d+", lower):
        cpu = re.search(r"(?im)^\s*CPU occupancy\s*:\s*(\d+)%", output)
        if cpu:
            return {"cpu_percent": int(cpu.group(1))}
    if re.fullmatch(r"display mem \d+/\d+", lower):
        memory = re.search(r"(?im)^\s*Memory occupancy\s*:\s*(\d+)%", output)
        if memory:
            return {"memory_percent": int(memory.group(1))}
    if re.fullmatch(r"display temperature \d+/\d+", lower):
        temperature = re.search(r"(?im)The temperature of the board\s*:\s*(-?\d+)C", output)
        if temperature:
            return {"temperature_c": int(temperature.group(1))}
    if (lower.startswith("display ont autofind") and
            "The automatically found ONTs do not exist" in output):
        return {"items": []}

    if re.fullmatch(r"display ont traffic \d+ \d+", lower):
        rates = re.findall(r"(?im)^\s*(up|down) traffic \(kbps\)\s*:\s*(\d+)", output)
        if len(rates) == 2:
            return {f"{direction.lower()}_kbps": int(value) for direction, value in rates}

    if re.fullmatch(r"display ont info \d+ \d+", lower):
        wanted = {"run state": "run_state", "config state": "config_state",
                  "match state": "match_state", "last down cause": "last_down_cause",
                  "ont distance(m)": "distance_m"}
        fields = {}
        for line in output.splitlines():
            match = re.fullmatch(r"\s*([^:]+?)\s*:\s*(.*?)\s*", line)
            if match:
                key = wanted.get(match.group(1).strip().lower())
                if key:
                    fields[key] = match.group(2).strip()
        if fields:
            state = fields.get("run_state", "").lower()
            cause = fields.get("last_down_cause", "").lower()
            alerts = []
            if "dying-gasp" in cause:
                alerts.append({"code": "power_loss" if state == "offline" else "historical_power_loss",
                               "severity": "warning" if state == "offline" else "info",
                               "message": "Última queda indica provável perda de alimentação da ONT; confirme a fonte e a energia no local." if state == "offline" else "Última queda indicou provável perda de alimentação; a ONT está online agora.",
                               "next_command": "display ont register-info <P> <ONT-ID>"})
            elif "los" in cause or "lob" in cause:
                alerts.append({"code": "optical_loss" if state == "offline" else "historical_optical_loss",
                               "severity": "warning" if state == "offline" else "info",
                               "message": "Última queda indica possível perda de sinal óptico; confira fibra, conectores e potência." if state == "offline" else "Última queda indicou possível perda de sinal óptico; a ONT está online agora.",
                               "next_command": "display ont register-info <P> <ONT-ID>"})
            elif re.search(r"\bsfi\b", cause):
                alerts.append({"code": "signal_fail" if state == "offline" else "historical_signal_fail",
                               "severity": "warning" if state == "offline" else "info",
                               "message": "Última queda indica falha de sinal da ONT (SFi); confira histórico e caminho óptico." if state == "offline" else "Última queda indicou falha de sinal da ONT (SFi); ela está online agora.",
                               "next_command": "display ont register-info <P> <ONT-ID>"})
            elif state == "offline":
                alerts.append({"code": "offline_unknown_cause", "severity": "warning",
                               "message": "ONT offline; a causa da queda não foi identificada nesta resposta.",
                               "next_command": "display ont register-info <P> <ONT-ID>"})
            if state == "online" and fields.get("config_state", "").lower() not in ("", "normal"):
                alerts.append({"code": "config_not_normal", "severity": "warning",
                               "message": "ONT online com estado de configuração diferente de normal; verifique provisionamento.",
                               "next_command": "display ont capability <P> <ONT-ID>"})
            if state == "online" and fields.get("match_state", "").lower() not in ("", "match"):
                alerts.append({"code": "profile_mismatch", "severity": "warning",
                               "message": "ONT online com perfil sem correspondência; verifique modelo e perfil provisionado.",
                               "next_command": "display ont capability <P> <ONT-ID>"})
            return {"fields": fields, "alerts": alerts}

    fields = {}
    if lower.startswith("display ont info by-sn") or lower.startswith("display port ddm-info"):
        for line in output.splitlines():
            match = re.fullmatch(r"\s*([^:]+?)\s*:\s*(.*?)\s*", line)
            if match:
                fields[match.group(1).strip()] = match.group(2).strip()
        if fields:
            return {"fields": fields}

    lines = [line.strip() for line in output.splitlines()
             if line.strip() and not RULE.fullmatch(line)]
    return {"lines": lines}


def filtered_data(data):
    return {"host": data["host"], "gpon": data["gpon"], "interface": data["interface"],
            "results": [{"command": result["command"],
                         "data": filter_output(result["command"], result["output"])}
                        for result in data["results"]]}


def read_commands(host, username, password, commands, *, port=22, gpon=None, interface=None,
                  read_timeout=60, known_hosts=None, ssh_client_factory=None):
    """Return {host, gpon, interface, results:[{command, output}]} without printing secrets.

    The OLT host key must be trusted in ~/.ssh/known_hosts or known_hosts.
    ``ssh_client_factory`` supports isolated tests without network access.
    """
    commands = [checked_command(command) for command in commands]
    if not commands:
        raise ValueError("informe ao menos um comando display")
    if gpon and not GPON.fullmatch(gpon):
        raise ValueError("gpon deve estar no formato frame/slot")
    if gpon and interface:
        raise ValueError("use gpon ou interface, não ambos")
    interface = interface or (f"gpon {gpon}" if gpon else None)
    if interface and not INTERFACE.fullmatch(interface):
        raise ValueError("interface deve ser gpon, mpu, mcu, scu ou giu seguido de frame/slot")
    port, read_timeout = int(port), int(read_timeout)
    if not 1 <= port <= 65535 or not 1 <= read_timeout <= 600:
        raise ValueError("porta ou read_timeout fora do intervalo permitido")
    if not all((host, username, password)):
        raise ValueError("host, username e password são obrigatórios")

    client = ssh_client_factory() if ssh_client_factory else paramiko.SSHClient()
    client.load_system_host_keys()
    if known_hosts:
        client.load_host_keys(known_hosts)
    client.set_missing_host_key_policy(paramiko.RejectPolicy())
    try:
        client.connect(host, port=port, username=username, password=password,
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
            if interface:
                run(channel, f"interface {interface}", 30)
            results = []
            for command in commands:
                results.append({"command": command, "output": run(channel, command, read_timeout)})
            return {"host": host, "gpon": gpon, "interface": interface, "results": results}
        finally:
            channel.close()
    finally:
        client.close()


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--command", action="append", required=True, help="Comando display; pode repetir")
    parser.add_argument("--gpon", help="Frame/slot da interface GPON, por exemplo 0/1")
    parser.add_argument("--interface", help="Modo de interface, por exemplo 'mpu 0/8' ou 'giu 0/17'")
    parser.add_argument("--format", choices=("txt", "json-bruto", "json-filtrado", "text", "json"),
                        default="txt")
    parser.add_argument("--read-timeout", type=int, default=60)
    args = parser.parse_args(argv)
    try:
        data = read_commands(
            os.environ.get("OLT_HOST"), os.environ.get("OLT_USER"), os.environ.get("OLT_PASS"),
            args.command, port=os.environ.get("OLT_PORT", "22"), gpon=args.gpon,
            interface=args.interface,
            read_timeout=args.read_timeout, known_hosts=os.environ.get("OLT_KNOWN_HOSTS"),
        )
    except Exception as exc:
        print(f"Erro na consulta à OLT: {type(exc).__name__}: {exc}", file=sys.stderr)
        return 1
    if args.format in ("json", "json-bruto"):
        print(json.dumps(data, ensure_ascii=False))
    elif args.format == "json-filtrado":
        print(json.dumps(filtered_data(data), ensure_ascii=False))
    else:
        for result in data["results"]:
            sys.stdout.write(result["output"])
    return 0


if __name__ == "__main__":
    sys.exit(main())
