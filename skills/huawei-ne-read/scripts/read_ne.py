#!/usr/bin/env python3
"""Consultas de leitura em roteadores Huawei NE por SSH verificado."""

import argparse
import json
import os
import re
import socket
import sys
import time

import paramiko


COMMANDS = {
    "version": "display version",
    "device": "display device",
    "cpu": "display cpu-usage",
    "memory": "display memory-usage",
    "alarms": "display alarm active",
    "interfaces": "display interface brief",
    "interface-descriptions": "display interface description",
    "bgp-peers": "display bgp peer",
    "ospf-peers": "display ospf peer brief",
    "mpls-interfaces": "display mpls interface",
    "mpls-ldp-peers": "display mpls ldp peer",
    "vpn-instances": "display ip vpn-instance",
    "domains": "display domain",
    "ip-pools": "display ip pool",
    "lldp": "display lldp neighbor brief",
    "routes": "display ip routing-table",
}
PROMPT = re.compile(r"(?m)^(?:<[^>\r\n]+>|\[[^\]\r\n]+\])[ \t]*\Z")
ANSI = re.compile(r"\x1b\[[0-?]*[ -/]*[@-~]")
PAGER = re.compile(r"(?i)-{3,}\s*more\s*-{3,}|press\s+(?:any key|space)")
CLI_ERROR = re.compile(
    r"(?im)^\s*(?:%\s*(?:error|unknown|unrecognized|incomplete|parameter|failure|invalid|too many)\b|"
    r"error:|failure:|unrecognized command|unknown command|incomplete command)"
)
VERSION = re.compile(r"\bV\d{3}R\d{3}C\d+(?:SPC\d+)?\b", re.I)
MAX_BYTES = 2 * 1024 * 1024


class ReadError(Exception):
    pass


def _transport(sock, **kwargs):
    transport = paramiko.Transport(sock, **kwargs)
    options = transport.get_security_options()
    if "ssh-rsa" not in options.key_types:
        options.key_types = tuple(options.key_types) + ("ssh-rsa",)
    return transport


def resolve_queries(queries):
    if not queries:
        raise ReadError("Informe ao menos uma consulta")
    resolved = []
    for query in queries:
        if query in COMMANDS:
            command = COMMANDS[query]
        else:
            raise ReadError(f"Consulta desconhecida: {query}")
        resolved.append((query, command))
    return resolved


def _read_prompt(channel, timeout):
    deadline = time.monotonic() + timeout
    data = bytearray()
    while time.monotonic() < deadline:
        if channel.recv_ready():
            chunk = channel.recv(min(65536, MAX_BYTES + 1 - len(data)))
            if not chunk:
                raise ReadError("Sessão SSH encerrada")
            data.extend(chunk)
            if len(data) > MAX_BYTES:
                raise ReadError("Resposta maior que 2 MiB")
            tail = ANSI.sub("", data[-2048:].decode("latin-1")).replace("\r", "").rstrip("\n")
            if PAGER.search(tail):
                raise ReadError("Paginação ativa na resposta")
            if PROMPT.search(tail):
                return ANSI.sub("", data.decode("utf-8", "replace")).replace("\r", "")
        elif channel.closed or channel.exit_status_ready():
            raise ReadError("Sessão SSH encerrada antes do prompt")
        else:
            time.sleep(0.02)
    raise ReadError("Tempo esgotado aguardando prompt")


def _run(channel, command, timeout):
    channel.sendall((command + "\n").encode("ascii"))
    output = _read_prompt(channel, timeout)
    lines = output.splitlines()
    while lines and not lines[0].strip():
        lines.pop(0)
    if lines and (lines[0].strip() == command or
                  re.search(r"[>\]]" + re.escape(command) + r"\s*\Z", lines[0].strip())):
        lines.pop(0)
    if lines and PROMPT.fullmatch(lines[-1]):
        lines.pop()
    output = "\n".join(lines).strip()
    if CLI_ERROR.search(output):
        raise ReadError(f"Comando rejeitado: {command}")
    return output


def filter_output(query, output):
    if query == "version":
        match = VERSION.search(output)
        if match:
            return {"version": match.group()}
    if query == "cpu":
        match = re.search(r"(?im)^\s*System cpu use rate is\s*:\s*(\d+)%", output)
        if match:
            return {"cpu_percent": int(match.group(1))}
    if query == "memory":
        total = re.search(r"(?im)^\s*System Total Memory Is:\s*(\d+) (Kbytes|bytes)", output)
        used = re.search(r"(?im)^\s*Total Memory Used Is:\s*(\d+) (Kbytes|bytes)", output)
        percent = re.search(r"(?im)^\s*Memory Using Percentage Is:\s*(\d+)%", output)
        if total and used and percent:
            return {"total_bytes": int(total.group(1)) * (1024 if total.group(2).lower() == "kbytes" else 1),
                    "used_bytes": int(used.group(1)) * (1024 if used.group(2).lower() == "kbytes" else 1),
                    "used_percent": int(percent.group(1))}
    return {"lines": [line.strip() for line in output.splitlines() if line.strip()]}


def read_commands(host, username, password, queries, *, port=22, known_hosts=None,
                  timeout=30, output_format="json-bruto"):
    """Executa somente consultas cadastradas e devolve resultados sem imprimir."""
    commands = resolve_queries(queries)
    if output_format not in ("json-bruto", "json-filtrado"):
        raise ReadError("Formato da API inválido")
    if not host or not username or not password or not known_hosts:
        raise ReadError("Host, usuário, senha e known_hosts aprovado são obrigatórios")
    try:
        port = int(port)
        timeout = int(timeout)
    except (TypeError, ValueError):
        raise ReadError("Porta ou timeout inválido") from None
    if not 1 <= port <= 65535 or not 1 <= timeout <= 300:
        raise ReadError("Porta ou timeout fora do intervalo permitido")
    client = paramiko.SSHClient()
    try:
        client.load_host_keys(known_hosts)
        client.set_missing_host_key_policy(paramiko.RejectPolicy())
        client.connect(host, port=port, username=username, password=password,
                       timeout=10, auth_timeout=10, banner_timeout=10,
                       look_for_keys=False, allow_agent=False, transport_factory=_transport)
        channel = client.invoke_shell(width=256, height=512)
        try:
            _read_prompt(channel, 20)
            _run(channel, "screen-length 0 temporary", 20)
            version_output = _run(channel, COMMANDS["version"], timeout)
            version_match = VERSION.search(version_output)
            results = []
            for query, command in commands:
                output = version_output if query == "version" else _run(channel, command, timeout)
                item = {"query": query, "command": command}
                item["data" if output_format == "json-filtrado" else "output"] = (
                    filter_output(query, output) if output_format == "json-filtrado" else output)
                results.append(item)
            return {"host": host, "version": version_match.group() if version_match else None,
                    "results": results}
        finally:
            channel.close()
    except (OSError, socket.timeout, paramiko.SSHException) as exc:
        raise ReadError(f"Falha SSH: {type(exc).__name__}") from None
    finally:
        client.close()


def main(argv=None):
    parser = argparse.ArgumentParser(description="Leitor Huawei NE de somente leitura")
    all_queries = sorted(COMMANDS)
    parser.add_argument("--query", action="append", choices=all_queries, required=True)
    parser.add_argument("--format", choices=("txt", "json-bruto", "json-filtrado"), default="txt")
    parser.add_argument("--timeout", type=int, default=30)
    parser.add_argument("--known-hosts", default=os.getenv("HUAWEI_NE_KNOWN_HOSTS"))
    args = parser.parse_args(argv)
    try:
        result = read_commands(os.getenv("HUAWEI_NE_HOST"), os.getenv("HUAWEI_NE_USER"),
                               os.getenv("HUAWEI_NE_PASS"), args.query,
                               port=os.getenv("HUAWEI_NE_PORT", "22"), known_hosts=args.known_hosts,
                               timeout=args.timeout,
                               output_format="json-bruto" if args.format == "txt" else args.format)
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
