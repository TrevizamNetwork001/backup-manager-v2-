#!/usr/bin/env bash
# Guided first installation. Advanced options remain available in install.sh.
set -euo pipefail

PROJECT=/opt/backup-manager-v2
PREFLIGHT=false
RESUME_REQUESTED=false
usage() {
    echo 'Uso: sudo bash setup.sh [--preflight] [--resume]'
    echo 'Pergunta apenas o endereço do painel e os dados de rede do FTP.'
    echo '--resume retoma somente esta mesma instância e preserva sua APP_KEY.'
}
for option in "$@"; do
    case "$option" in
        --preflight) PREFLIGHT=true ;;
        --resume) RESUME_REQUESTED=true ;;
        --help|-h) usage; exit 0 ;;
        *) usage >&2; exit 2 ;;
    esac
done
if ((EUID != 0)); then
    echo 'Execute como root: sudo bash setup.sh' >&2
    exit 1
fi
if [[ ! -f "$PROJECT/install.sh" || "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)" != "$PROJECT" ]]; then
    echo "Coloque o projeto em $PROJECT antes de executar setup.sh." >&2
    exit 1
fi

route=''
if command -v ip >/dev/null 2>&1; then
    route=$(ip -4 route get 1.1.1.1 2>/dev/null || true)
fi
detected_interface=$(awk '{for (i = 1; i <= NF; i++) if ($i == "dev") {print $(i + 1); exit}}' <<< "$route")
detected_ip=$(awk '{for (i = 1; i <= NF; i++) if ($i == "src") {print $(i + 1); exit}}' <<< "$route")

RESUME=false
if [[ -f "$PROJECT/.env" || -f "$PROJECT/app/.env" ]]; then
    if [[ "$RESUME_REQUESTED" != true ]]; then
        echo 'Esta pasta já contém segredos. Use --resume somente para esta mesma instância; em novo cliente, use um checkout limpo sem arquivos .env.' >&2
        exit 1
    fi
    RESUME=true
    if [[ ! -f "$PROJECT/.env" || ! -f "$PROJECT/app/.env" ]]; then
        echo 'Instalação parcial: revise os dois arquivos .env antes de retomar.' >&2
        exit 1
    fi
    url=$(sed -n 's/^APP_URL=//p' "$PROJECT/app/.env" | tail -1)
    ftp_interface=$detected_interface
    ftp_destination=$detected_ip
    if [[ -f /etc/backup-manager-v2/ftp-acl.env ]]; then
        ftp_interface=$(sed -n 's/^BACKUP_FTP_ACL_INTERFACE=//p' /etc/backup-manager-v2/ftp-acl.env | tail -1)
        ftp_destination=$(sed -n 's/^BACKUP_FTP_ACL_DESTINATION=//p' /etc/backup-manager-v2/ftp-acl.env | tail -1)
    fi
    ftp_passive_address=$(sed -n 's/^BACKUP_FTP_PASSIVE_ADDRESS=//p' "$PROJECT/.env" | tail -1)
else
    if [[ "$RESUME_REQUESTED" == true ]]; then
        echo 'Nenhuma instalação anterior para retomar.' >&2
        exit 1
    fi
    if [[ "$(git -C "$PROJECT" symbolic-ref --quiet --short HEAD 2>/dev/null || true)" == main ]]; then
        if [[ -n "$(git -C "$PROJECT" status --porcelain)" ]]; then
            echo 'O checkout contém alterações locais. Revise-as antes de instalar a release mais recente.' >&2
            exit 1
        fi
        if ! git -C "$PROJECT" fetch --tags origin; then
            echo 'Não foi possível consultar as releases publicadas. Verifique o acesso ao GitHub e tente novamente.' >&2
            exit 1
        fi
        latest_tag=''
        while IFS= read -r candidate; do
            if [[ "$candidate" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
                latest_tag=$candidate
            fi
        done < <(git -C "$PROJECT" tag --list | sort -V)
        if [[ -z "$latest_tag" || "$(git -C "$PROJECT" show "$latest_tag:VERSION" 2>/dev/null)" != "${latest_tag#v}" ]]; then
            echo 'Nenhuma release válida foi encontrada. Instalação interrompida.' >&2
            exit 1
        fi
        if [[ "$(git -C "$PROJECT" rev-parse HEAD)" != "$(git -C "$PROJECT" rev-parse "$latest_tag^{commit}")" ]]; then
            git -C "$PROJECT" checkout --detach "$latest_tag"
        fi
        echo "Release selecionada para instalação: $latest_tag"
    fi
    if [[ ! -t 0 ]]; then
        echo 'Execute setup.sh em um terminal para informar os dados de rede.' >&2
        exit 1
    fi
    read -r -p "URL HTTPS do painel [https://${detected_ip:-IP_DA_VM}]: " url
    url=${url:-https://${detected_ip:-}}
    read -r -p "Interface de rede do FTP [${detected_interface:-informar}]: " ftp_interface
    ftp_interface=${ftp_interface:-$detected_interface}
    read -r -p "IPv4 recebido pela VM após NAT [${detected_ip:-informar}]: " ftp_destination
    ftp_destination=${ftp_destination:-$detected_ip}
    read -r -p "IPv4 anunciado aos equipamentos no FTP [${ftp_destination:-informar}]: " ftp_passive_address
    ftp_passive_address=${ftp_passive_address:-$ftp_destination}
fi

arguments=(--url "$url" --ftp-interface "$ftp_interface" --ftp-destination "$ftp_destination"
    --ftp-passive-address "$ftp_passive_address")
if [[ "$RESUME" == true ]]; then
    arguments+=(--resume)
    if [[ -f /etc/backup-manager-v2/ftp-deferred ||
          ! -e /etc/backup-manager-v2/ftp-acl.env && ! -e /etc/backup-manager-v2/ftp-acl.json ]]; then
        arguments+=(--defer-ftp)
    else
        mapfile -t existing_cidrs < <(python3 -c 'import json; print("\n".join(json.load(open("/etc/backup-manager-v2/ftp-acl.json"))["cidrs"]))')
        for cidr in "${existing_cidrs[@]}"; do
            arguments+=(--ftp-allow-cidr "$cidr")
        done
    fi
else
    for cidr in 10.0.0.0/8 172.16.0.0/12 192.168.0.0/16 100.64.0.0/10; do
        arguments+=(--ftp-allow-cidr "$cidr")
    done
fi
if [[ "$PREFLIGHT" == true ]]; then
    arguments+=(--preflight)
fi

exec bash "$PROJECT/install.sh" "${arguments[@]}"
