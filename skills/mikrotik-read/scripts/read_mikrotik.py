#!/usr/bin/env python3
"""Consultas RouterOS por SSH, independentes do Backup Manager."""
import argparse
import base64
import hashlib
import json
import os
import re
import socket
import sys
import time

import paramiko


COMMANDS = {
    "system": "/system resource print",
    "identity": "/system identity print",
    "clock": "/system clock print",
    "board": "/system routerboard print",
    "health": "/system health print",
    "log-errors": '/log print where topics~"error|critical"',
    "interfaces": "/interface print terse",
    "interface-count": "/interface print count-only",
    "interface-stats": "/interface print stats",
    "ethernet": "/interface ethernet print terse",
    "ethernet-monitor": "/interface ethernet monitor [find] once",
    "bonding": "/interface bonding print detail",
    "bonding-count": "/interface bonding print count-only",
    "bonding-monitor-0": "/interface bonding monitor 0 once",
    "bridge-ports": "/interface bridge port print terse",
    "bridge-vlans": "/interface bridge vlan print terse",
    "vlans": "/interface vlan print terse",
    "ip-addresses": "/ip address print terse",
    "routes": "/ip route print terse",
    "route-count": "/ip route print count-only",
    "arp": "/ip arp print terse",
    "neighbors": "/ip neighbor print terse",
    "bgp6": "/routing bgp peer print detail",
    "bgp7-connections": "/routing/bgp/connection print detail",
    "bgp7-sessions": "/routing/bgp/session print detail",
    "ospf6": "/routing ospf neighbor print detail",
    "ospf7": "/routing/ospf/neighbor print detail",
    "ospf-instance-count": "/routing/ospf/instance print count-only",
    "ospfv3-instance-count": "/routing/ospf/instance print count-only where version=3",
    "ospf-neighbor-count": "/routing/ospf/neighbor print count-only",
    "ipv6-address-count": "/ipv6 address print count-only",
    "ipv6-route-count": "/ipv6 route print count-only",
    "ipv6-static-route-count": "/ipv6 route print count-only where static",
    "ipv6-dynamic-route-count": "/ipv6 route print count-only where dynamic",
    "ipv6-neighbor-count": "/ipv6 neighbor print count-only",
    "firewall-filter-count": "/ip firewall filter print count-only",
    "firewall-nat-count": "/ip firewall nat print count-only",
    "firewall-nat-stats": "/ip firewall nat print stats",
    "connection-tracking": "/ip firewall connection tracking print",
    "firewall-connections-count": "/ip firewall connection print count-only",
    "cpu-profile": "/tool profile duration=1",
    "ppp-count": "/ppp active print count-only",
    "ppp-active": "/ppp active print terse",
    "pppoe-active-count": "/ppp active print count-only where service=pppoe",
    "pppoe-server-count": "/interface pppoe-server server print count-only",
    "hotspot-count": "/ip hotspot active print count-only",
    "queues": "/queue tree print terse",
    "snmp": "/snmp print",
    "wireless-count": "/interface wireless registration-table print count-only",
    "capsman-count": "/caps-man registration-table print count-only",
}
COUNT_KEYS = {key for key in COMMANDS if key.endswith("-count")}
COUNT_KEYS |= {"firewall-connections-count"}
NAME_RE = re.compile(r"^[A-Za-z0-9_.:+-]{1,64}$")
ERROR_RE = re.compile(r"^(?:bad command name|expected command name|syntax error|input does not match|no such item|failure:|expected end of command)", re.I)
MAX_OUTPUT = 2 * 1024 * 1024


class ReadError(Exception):
    pass


def _key_fingerprint(key):
    return "SHA256:" + base64.b64encode(hashlib.sha256(key.asbytes()).digest()).decode().rstrip("=")


def _transport(sock, **kwargs):
    transport = paramiko.Transport(sock, **kwargs)
    options = transport.get_security_options()
    if "ssh-rsa" not in options.key_types:
        options.key_types = tuple(options.key_types) + ("ssh-rsa",)
    return transport


def _client(host, port, username, password, known_hosts):
    if not known_hosts:
        raise ReadError("Informe MIKROTIK_KNOWN_HOSTS ou --known-hosts com a chave SSH previamente validada")
    client = paramiko.SSHClient()
    try:
        client.load_host_keys(known_hosts)
    except OSError as exc:
        raise ReadError(f"Não foi possível ler known_hosts: {exc.strerror}") from None
    client.set_missing_host_key_policy(paramiko.RejectPolicy())
    try:
        client.connect(host, port=port, username=username, password=password,
                       timeout=10, auth_timeout=10, banner_timeout=10,
                       look_for_keys=False, allow_agent=False, transport_factory=_transport)
    except paramiko.BadHostKeyException:
        client.close()
        raise ReadError("Chave SSH do equipamento diverge da chave aprovada") from None
    except paramiko.AuthenticationException:
        client.close()
        raise ReadError("Falha na autenticação SSH") from None
    except (OSError, paramiko.SSHException) as exc:
        client.close()
        raise ReadError(f"Falha SSH: {type(exc).__name__}") from None
    return client


def _run(client, command, timeout):
    channel = None
    try:
        channel = client.get_transport().open_session(timeout=10)
        channel.settimeout(1)
        channel.exec_command(command)
        chunks, errors = [], []
        size = 0
        deadline = time.monotonic() + timeout
        while True:
            if time.monotonic() > deadline:
                raise ReadError(f"Tempo esgotado: {command}")
            for ready, recv, target in ((channel.recv_ready, channel.recv, chunks),
                                        (channel.recv_stderr_ready, channel.recv_stderr, errors)):
                if ready():
                    chunk = recv(65536)
                    size += len(chunk)
                    if size > MAX_OUTPUT:
                        raise ReadError(f"Saída excede {MAX_OUTPUT} bytes: {command}")
                    target.append(chunk)
            if channel.exit_status_ready() and not channel.recv_ready() and not channel.recv_stderr_ready():
                break
            time.sleep(0.02)
        output = b"".join(chunks).decode("utf-8", "replace").strip()
        error = b"".join(errors).decode("utf-8", "replace").strip()
        status = channel.recv_exit_status()
        # RouterOS may return exit 0 even for a CLI syntax error.
        if status or error or ERROR_RE.match(output):
            raise ReadError(f"Comando rejeitado ({command}): {error or output[:160] or 'exit '+str(status)}")
        return output
    except (socket.timeout, TimeoutError):
        raise ReadError(f"Tempo esgotado: {command}") from None
    except paramiko.SSHException:
        raise ReadError(f"Falha na sessão SSH: {command}") from None
    finally:
        if channel is not None:
            channel.close()


def _parse(output, key):
    if key in COUNT_KEYS:
        return {"count": int(output)} if output.isdigit() else {"lines": output.splitlines()}
    if key == "bonding-monitor-0":
        monitor = {}
        current_field = None
        for line in output.splitlines():
            match = re.match(r"^\s*([\w-]+):\s*(.*?)\s*$", line)
            if match:
                current_field = match.group(1)
                monitor[current_field] = match.group(2)
            elif current_field in ("active-ports", "inactive-ports") and line.strip():
                monitor[current_field] = ",".join(filter(None, (monitor[current_field], line.strip())))
        if monitor:
            return monitor
    fields = {}
    for line in output.splitlines():
        match = re.match(r"^\s*([\w-]+):\s*(.*?)\s*$", line)
        if match:
            fields[match.group(1)] = match.group(2)
    if fields and len(fields) >= max(1, len(output.splitlines()) - 1):
        if key == "system":
            def memory_bytes(value):
                match = re.fullmatch(r"([\d.]+)(B|KiB|MiB|GiB|TiB)", value)
                if not match:
                    return None
                return float(match.group(1)) * 1024 ** ("B", "KiB", "MiB", "GiB", "TiB").index(match.group(2))

            free = memory_bytes(fields.get("free-memory", ""))
            total = memory_bytes(fields.get("total-memory", ""))
            if free is not None and total and 0 <= free <= total:
                fields["memory-used-percent"] = round((1 - free / total) * 100, 1)
        return fields
    if key == "health" and "Columns: NAME, VALUE, TYPE" in output:
        metrics = {}
        for line in output.splitlines():
            match = re.match(r"^\s*\d+\s{2,}([\w-]+)\s{2,}(\S+)\s{2,}(\S+)", line)
            if match:
                metrics[match.group(1)] = match.group(2) + match.group(3)
        if metrics:
            return metrics
    return {"lines": output.splitlines()}


def _commands(keys, version):
    resolved = []
    parts = version.split(".", 2)
    major = int(parts[0])
    minor = int(parts[1]) if len(parts) > 1 else 0
    for key in keys:
        if key == "bgp":
            key = "bgp6" if major < 7 else "bgp7-sessions"
        elif key == "ospf":
            key = "ospf6" if major < 7 else "ospf7"
        if key not in COMMANDS:
            raise ReadError(f"Consulta desconhecida: {key}")
        if (major < 7 and (key.startswith("bgp7") or key == "ospf7"
                           or key in {"ospf-instance-count", "ospfv3-instance-count", "ospf-neighbor-count"})) or (major >= 7 and key == "bgp6"):
            raise ReadError(f"Consulta {key} incompatível com RouterOS {version}")
        if (major, minor) < (6, 48) and key == "bonding-monitor-0":
            raise ReadError("Monitor de bonding requer RouterOS 6.48 ou posterior")
        resolved.append((key, COMMANDS[key]))
    return resolved


def read_commands(host, username, password, queries, *, port=22, known_hosts=None,
                  timeout=20, output_format="json-bruto"):
    """Executa somente consultas do catálogo. Retorna dicionário; nunca grava arquivos no roteador."""
    if not host or not username or not password or not queries:
        raise ReadError("Host, usuário, senha e ao menos uma consulta são obrigatórios")
    client = _client(host, int(port), username, password, known_hosts)
    try:
        resource = _run(client, COMMANDS["system"], timeout)
        match = re.search(r"(?m)^\s*version:\s*(\d+\.\S+)", resource)
        if not match:
            raise ReadError("Não foi possível identificar a versão RouterOS")
        version = match.group(1)
        results = []
        for key, command in _commands(queries, version):
            output = resource if key == "system" else _run(client, command, timeout)
            results.append({"query": key, "command": command,
                            "data": _parse(output, key)} if output_format == "json-filtrado" else
                           {"query": key, "command": command, "output": output})
        return {"host": host, "version": version, "results": results}
    finally:
        client.close()


def main(argv=None):
    parser = argparse.ArgumentParser(description="Consultas RouterOS de somente leitura")
    parser.add_argument("--query", action="append", choices=sorted(COMMANDS) + ["bgp", "ospf"], required=True)
    parser.add_argument("--format", choices=["txt", "json-bruto", "json-filtrado"], default="txt")
    parser.add_argument("--known-hosts", default=os.getenv("MIKROTIK_KNOWN_HOSTS") or os.path.expanduser("~/.ssh/known_hosts"))
    parser.add_argument("--timeout", type=int, default=20)
    args = parser.parse_args(argv)
    try:
        result = read_commands(os.getenv("MIKROTIK_HOST"), os.getenv("MIKROTIK_USER"),
                               os.getenv("MIKROTIK_PASS"), args.query,
                               port=int(os.getenv("MIKROTIK_PORT", "22")),
                               known_hosts=args.known_hosts, timeout=args.timeout,
                               output_format=args.format)
        if args.format == "txt":
            print("\n\n".join(item["output"] for item in result["results"]))
        else:
            print(json.dumps(result, ensure_ascii=False, indent=2))
    except (ReadError, ValueError) as exc:
        print(f"Erro: {exc}", file=sys.stderr)
        return 2
    return 0


if __name__ == "__main__":
    sys.exit(main())
