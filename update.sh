#!/usr/bin/env bash
# Update an installed instance to a locally available, reviewed release tag.
set -euo pipefail
umask 077

PROJECT=/opt/backup-manager-v2
TAG=''
LATEST=false
PREFLIGHT=false
UPDATES_REPOSITORY=TrevizamNetwork001/backup-manager-updates
SOURCE_REPOSITORY=TrevizamNetwork001/backup-manager-v2-

usage() {
    echo 'Uso: sudo bash update.sh (--tag vMAJOR.MINOR.PATCH | --latest) [--preflight]' >&2
}

while (($#)); do
    case "$1" in
        --tag)
            if (($# < 2)); then usage; exit 2; fi
            TAG=$2
            shift 2 ;;
        --latest) LATEST=true; shift ;;
        --preflight) PREFLIGHT=true; shift ;;
        --help|-h) usage; exit 0 ;;
        *) usage; exit 2 ;;
    esac
done

if [[ "$LATEST" == true && -n "$TAG" || "$LATEST" == false && -z "$TAG" ]]; then
    usage
    exit 2
fi
if ((EUID != 0)); then echo 'Execute como root.' >&2; exit 1; fi
cd "$PROJECT"
for program in git docker python3; do
    if ! command -v "$program" >/dev/null 2>&1; then echo "Falta $program." >&2; exit 1; fi
done
if [[ "$LATEST" == true ]] && ! command -v curl >/dev/null 2>&1; then
    echo 'Falta curl para consultar o canal de atualizações.' >&2; exit 1
fi
docker compose version >/dev/null
if [[ ! -f .env || ! -f app/.env ]]; then
    echo 'Instalação incompleta: arquivos .env ausentes.' >&2; exit 1
fi
if [[ -n "$(git status --porcelain --untracked-files=all)" ]]; then
    echo 'Checkout contém alterações locais. Preserve-as antes de atualizar.' >&2; exit 1
fi
if [[ "$LATEST" == true ]]; then
    MANIFEST=$(curl --fail --silent --show-error \
        --header 'Accept: application/vnd.github.raw+json' \
        "https://api.github.com/repos/$UPDATES_REPOSITORY/contents/latest.json") || {
        echo 'Não foi possível consultar o canal de atualizações. O repositório precisa estar público e acessível.' >&2
        exit 1
    }
    read -r TAG EXPECTED_SHA < <(python3 -c '
import json, re, sys
try:
    data = json.load(sys.stdin)
    version = data["version"]
    tag = data["tag"]
    sha = data["commit"]
    if data.get("schema_version") != 1 or data.get("source_repository") != sys.argv[1]:
        raise ValueError("invalid release source")
    if not isinstance(version, str) or not re.fullmatch(r"(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)", version):
        raise ValueError("invalid version")
    if tag != "v" + version or not isinstance(sha, str) or not re.fullmatch(r"[0-9a-f]{40}", sha):
        raise ValueError("invalid release identity")
    print(tag, sha)
except (KeyError, TypeError, ValueError, json.JSONDecodeError):
    sys.exit("Canal de atualizações inválido.")
' "$SOURCE_REPOSITORY" <<< "$MANIFEST")
    if [[ -z "$TAG" || -z "$EXPECTED_SHA" ]]; then
        echo 'Canal de atualizações inválido.' >&2; exit 1
    fi
    git fetch origin "refs/tags/$TAG:refs/tags/$TAG"
fi
if [[ ! "$TAG" =~ ^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$ ]]; then
    usage
    exit 2
fi
if ! git show-ref --verify --quiet "refs/tags/$TAG"; then
    echo "Tag $TAG ausente. Busque e revise a release antes de executar este script." >&2; exit 1
fi
if [[ "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)" != "$PROJECT" ]]; then
    RELEASE_SCRIPT_SHA=$(git rev-parse "refs/tags/$TAG:update.sh" 2>/dev/null) || {
        echo 'O script de atualização não está na release solicitada.' >&2; exit 1;
    }
    if [[ "$(git hash-object "${BASH_SOURCE[0]}")" != "$RELEASE_SCRIPT_SHA" ]]; then
        echo 'O script externo não corresponde ao da release solicitada.' >&2; exit 1
    fi
fi
TARGET_SHA=$(git rev-parse "refs/tags/$TAG^{commit}")
if [[ "$LATEST" == true && "$TARGET_SHA" != "$EXPECTED_SHA" ]]; then
    echo 'O commit da tag não corresponde ao canal de atualizações.' >&2; exit 1
fi
CURRENT_SHA=$(git rev-parse HEAD)
TARGET_VERSION=$(git show "$TARGET_SHA:VERSION" 2>/dev/null | tr -d '\r\n')
if [[ "$TARGET_VERSION" != "${TAG#v}" ]]; then
    echo "VERSION da tag $TAG não corresponde à versão solicitada." >&2; exit 1
fi
if [[ "$CURRENT_SHA" == "$TARGET_SHA" ]]; then
    echo "A versão $TAG já está instalada. Não é necessário atualizar."
    exit 0
fi
if ! git merge-base --is-ancestor "$CURRENT_SHA" "$TARGET_SHA"; then
    echo 'A release não descende do commit instalado. Revise a mudança manualmente.' >&2; exit 1
fi
docker compose config --quiet
if [[ "$PREFLIGHT" == true ]]; then
    echo "Pré-verificação aprovada: $CURRENT_SHA → $TARGET_SHA ($TAG). Código e dados não alterados."
    exit 0
fi
if [[ ! -t 0 || ! -t 1 ]]; then
    echo 'Execute a atualização em um terminal interativo.' >&2; exit 1
fi

restore_code() {
    echo "Falha na atualização. Restaurando código e containers do commit $CURRENT_SHA." >&2
    (umask 022; git -c advice.detachedHead=false switch --detach "$CURRENT_SHA") || return 1
    git ls-files -z | xargs -0 -r chmod a+r || return 1
    docker compose build || return 1
    docker run --rm -e COMPOSER_ALLOW_SUPERUSER=1 -v "$PROJECT/app:/var/www/html" -w /var/www/html \
        --entrypoint composer backup-manager-v2-app install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts || return 1
    chmod -R a+rX app/vendor || return 1
    chown -R 65534:33 app/bootstrap/cache || return 1
    chmod -R g+rX app/bootstrap/cache || return 1
    docker compose up -d || return 1
    docker compose exec -T app php artisan package:discover --ansi || return 1
    docker compose restart app scheduler engine || return 1
    docker compose exec -T app php artisan system:recovery-check
}

on_error() {
    local status=$?
    trap - ERR
    if [[ "$SWITCHED" == true ]]; then
        if ! restore_code; then
            echo 'Retorno automático incompleto. Consulte o backup e o estado da instância antes de agir.' >&2
        fi
        if [[ "$MIGRATIONS_STARTED" == true ]]; then
            echo 'Migrations podem ter sido aplicadas. O retorno de código não desfaz o schema; revise-o antes de operar.' >&2
        fi
    fi
    exit "$status"
}

SWITCHED=false
MIGRATIONS_STARTED=false
trap on_error ERR

echo 'Criando backup do banco antes da atualização.'
bash scripts/system-backup.sh
echo 'Confirme a custódia externa da APP_KEY e dos artefatos; o dump não os contém.'
read -r -p 'Para continuar com a atualização, digite ATUALIZAR: ' CONFIRMATION
if [[ "$CONFIRMATION" != ATUALIZAR ]]; then
    echo 'Atualização cancelada após o backup.'
    exit 1
fi

SWITCHED=true
# Keep the private umask for backups while making checked-out source readable
# by the app container, which runs as a different user.
(umask 022; git -c advice.detachedHead=false switch --detach "$TARGET_SHA")
git ls-files -z | xargs -0 -r chmod a+r
docker compose config --quiet
build_required=false
if ! git diff --quiet "$CURRENT_SHA" "$TARGET_SHA" -- compose.yml docker/ engine/requirements.txt; then
    build_required=true
else
    # Application code is mounted into the containers. Reuse local images when
    # their build inputs did not change, but rebuild if an image is missing.
    build_images=$(docker compose config --format json | python3 -c '
import json, sys
config = json.load(sys.stdin)
for service, definition in config["services"].items():
    if "build" in definition:
        print(definition.get("image") or config["name"] + "-" + service)
') || build_required=true
    if [[ "$build_required" == false && -n "$build_images" ]]; then
        while IFS= read -r image; do
            if ! docker image inspect "$image" >/dev/null 2>&1; then
                build_required=true
                break
            fi
        done <<< "$build_images"
    else
        build_required=true
    fi
fi
if [[ "$build_required" == true ]]; then
    echo 'Construindo imagens: a release alterou a infraestrutura ou falta uma imagem local.'
    docker compose pull --ignore-buildable --policy always
    docker compose build --pull
else
    echo 'Imagens existentes reutilizadas; esta release altera apenas código ou configuração montada.'
fi
docker run --rm -e COMPOSER_ALLOW_SUPERUSER=1 -v "$PROJECT/app:/var/www/html" -w /var/www/html \
    --entrypoint composer backup-manager-v2-app install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts
chmod -R a+rX app/vendor
chown -R 65534:33 app/bootstrap/cache
chmod -R g+rX app/bootstrap/cache
docker compose up -d
docker compose exec -T app php artisan package:discover --ansi
docker compose restart app scheduler engine
install -m 0664 -o 65534 -g 33 /dev/null app/storage/app/ftp-acl-request
install -m 0644 scripts/backup-manager-ftp-acl.service scripts/backup-manager-ftp-acl.timer scripts/backup-manager-ftp-acl.path /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now backup-manager-ftp-acl.timer backup-manager-ftp-acl.path
MIGRATIONS_STARTED=true
docker compose exec -T app php artisan migrate --force --no-interaction
docker compose exec -T app php artisan system:recovery-check
if ! docker compose exec -T app php artisan engine:health; then
    echo 'O diagnóstico do motor apresentou alertas; revise-os após a atualização.' >&2
fi
trap - ERR
echo "Atualização para $TAG concluída ($TARGET_SHA)."
