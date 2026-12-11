#!/usr/bin/env bash
# Choose a published release from an SSH session, then use the guarded updater.
set -euo pipefail

PROJECT=/opt/backup-manager-v2
SOURCE=https://github.com/TrevizamNetwork001/backup-manager-v2-.git

if (($#)); then
    echo 'Uso: sudo bash upgrade.sh' >&2
    exit 2
fi
if ((EUID != 0)); then
    echo 'Execute como root: sudo bash upgrade.sh' >&2
    exit 1
fi
if [[ ! -t 0 || ! -t 1 ]]; then
    echo 'Execute em uma sessão SSH interativa.' >&2
    exit 1
fi
if [[ "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)" != "$PROJECT" ]]; then
    echo "O checkout precisa estar em $PROJECT." >&2
    exit 1
fi
cd "$PROJECT"
if [[ -n "$(git status --porcelain --untracked-files=all)" ]]; then
    echo 'Checkout contém alterações locais. Preserve-as antes de atualizar.' >&2
    exit 1
fi

REMOTE_TAGS=$(git ls-remote --refs --tags "$SOURCE") || {
    echo 'Não foi possível consultar as releases no GitHub.' >&2
    exit 1
}
mapfile -t RELEASES < <(printf '%s\n' "$REMOTE_TAGS" |
    awk '$2 ~ /^refs\/tags\/v[0-9]+\.[0-9]+\.[0-9]+$/ {sub(/^refs\/tags\//, "", $2); print $2}' |
    sort -V -r | sed -n '1,20p')
if ((${#RELEASES[@]} == 0)); then
    echo 'Nenhuma release disponível.' >&2
    exit 1
fi

echo "Versão instalada: $(cat VERSION)"
echo 'Releases disponíveis:'
for index in "${!RELEASES[@]}"; do
    printf '  %2d) %s\n' "$((index + 1))" "${RELEASES[$index]}"
done
read -r -p 'Escolha o número da release (ou Enter para cancelar): ' CHOICE
if [[ -z "$CHOICE" ]]; then
    echo 'Atualização cancelada.'
    exit 0
fi
if [[ ! "$CHOICE" =~ ^[0-9]+$ ]] || ((10#$CHOICE < 1 || 10#$CHOICE > ${#RELEASES[@]})); then
    echo 'Número de release inválido.' >&2
    exit 2
fi
TAG=${RELEASES[$((10#$CHOICE - 1))]}

git fetch --no-tags "$SOURCE" "refs/tags/$TAG:refs/tags/$TAG"
bash update.sh --tag "$TAG" --preflight
echo "Iniciando a atualização para $TAG. O script criará um backup e pedirá confirmação antes de trocar o código."
bash update.sh --tag "$TAG"
