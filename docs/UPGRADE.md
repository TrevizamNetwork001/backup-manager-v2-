# Upgrade — Backup Manager V2

Procedimento manual para atualizar uma instância instalada pelo `install.sh`.
O operador escolhe uma release e executa o script no host. O painel não recebe
acesso ao Docker nem executa a atualização.

## Atualização por release

### Primeira atualização de uma instalação existente

Instalações anteriores à `v2.6.22` ainda não têm o menu de releases. A versão
antiga do `update.sh` também pode falhar ao executar o Composer sem acesso à
rede do PostgreSQL. Em uma sessão SSH como **root**, carregue o atualizador da
release `v2.6.34` fora do checkout e execute-o diretamente:

```bash
cd /opt/backup-manager-v2
git fetch https://github.com/TrevizamNetwork001/backup-manager-v2-.git refs/tags/v2.6.34:refs/tags/v2.6.34
git show v2.6.34:update.sh > /root/backup-manager-update-v2.6.34.sh
bash /root/backup-manager-update-v2.6.34.sh --tag v2.6.34 --preflight
bash /root/backup-manager-update-v2.6.34.sh --tag v2.6.34
rm -f /root/backup-manager-update-v2.6.34.sh
```

O script externo só é aceito se seu conteúdo corresponder exatamente ao
`update.sh` da tag. O comando `--preflight` confere o checkout, a tag e a
configuração sem trocar o código nem os dados. A execução cria um dump do
PostgreSQL antes de pedir a confirmação `ATUALIZAR`. Preserve também a
`APP_KEY` e os artefatos de backup fora do servidor; o dump não inclui esses
dois itens. Se alguma etapa falhar, interrompa a sequência antes de executar
o próximo comando.

### Próximas atualizações pelo menu SSH

```bash
cd /opt/backup-manager-v2
sudo bash upgrade.sh
```

O menu mostra as 20 releases mais recentes do repositório público do código.
Digite o número da opção ou a tag exibida. O script baixa a tag escolhida, executa
a pré-verificação e chama `update.sh`, que faz o backup e pede confirmação
antes de trocar o código. Não é preciso token GitHub nos servidores dos
clientes. O processo é manual; nenhum cliente atualiza sozinho.

### Canal da release recomendada

O repositório `TrevizamNetwork001/backup-manager-updates` publica `latest.json`
com a versão, a tag e o commit da release recomendada. O código continua
vindo do repositório principal. **Para usar o canal sem token, esse repositório
precisa estar público.** Enquanto estiver privado, use o menu `upgrade.sh`
ou uma tag específica. Depois de torná-lo público, também será possível:

```bash
sudo bash update.sh --latest --preflight
sudo bash update.sh --latest
```

O atualizador confere que a tag do código aponta exatamente para o commit
anunciado e que `VERSION` corresponde à versão publicada. Um erro de acesso
ou uma divergência interrompe a atualização antes de trocar o código.

Para publicar uma atualização, publique primeiro uma tag no repositório
principal com `VERSION` correspondente; depois atualize `latest.json` no
repositório de updates com `schema_version: 1`, `source_repository`, `version`,
`tag` e o SHA completo de `commit`. O formato é:

```json
{"schema_version":1,"source_repository":"TrevizamNetwork001/backup-manager-v2-","version":"2.6.22","tag":"v2.6.22","commit":"890b160300aba7581b6f0ee39fa4f32efe5616ad"}
```

O canal indica uma release; ele não executa atualizações automaticamente.
Cada servidor ainda passa pela pré-verificação, pelo backup e pela confirmação
interativa do script.

A release precisa existir como tag local `vMAJOR.MINOR.PATCH`, apontar para um
commit descendente do instalado e conter `VERSION` com o mesmo número, sem o
prefixo `v`. Busque e revise a tag da origem antes de executar. O script não
busca tags nem publica releases por conta própria.

```bash
cd /opt/backup-manager-v2
sudo git fetch https://github.com/TrevizamNetwork001/backup-manager-v2-.git refs/tags/v2.6.22:refs/tags/v2.6.22
git show --stat v2.6.22
sudo bash update.sh --tag v2.6.22 --preflight
sudo bash update.sh --tag v2.6.22
```

Substitua `v2.6.22` pela release publicada e aprovada. A pré-verificação lê o
checkout e a configuração, sem alterar a instância. A execução exige checkout
limpo e terminal interativo. Primeiro cria um dump com manifesto; só troca o
código após o operador confirmar que a APP_KEY e os artefatos estão protegidos
fora do servidor. Em seguida, reconstrói imagens, instala dependências do PHP,
recria os containers necessários, aplica migrations e verifica recuperação e
saúde do motor. Em caso de falha, tenta restaurar o commit, as dependências e
os containers anteriores. **Migrations já aplicadas não são revertidas
automaticamente**; se o schema novo for incompatível com o código antigo, o
operador precisa analisar e restaurar de acordo com o procedimento de
[recuperação](DISASTER_RECOVERY.md). O dump não contém APP_KEY nem artefatos.

`VERSION` é `2.6.22` na release `v2.6.22`. A tag identifica o código publicado;
cada instalação ainda precisa cumprir as verificações operacionais e a custódia
dos dados descritas no [checklist de produção](RELEASE_CHECKLIST.md).

## Procedimento por commit (legado)

## Antes de atualizar

1. **Backup do banco**: `bash scripts/system-backup.sh` (gera dump +
   manifesto com checksum em `database/backups/`, ver
   [docs/DISASTER_RECOVERY.md](DISASTER_RECOVERY.md)). O host precisa de
   Docker Compose e Python 3; PHP só é necessário dentro do contêiner `app`.
2. **Preservar a APP_KEY**: confirme que o valor atual de `APP_KEY` no `.env`
   está salvo em um lugar seguro e separado (cofre de segredos) — nunca gerar
   uma nova chave neste processo.
3. **Conferir `.env` contra `.env.example`**: novas variáveis introduzidas
   por uma fase (ex.: `BACKUP_ENGINE_HEALTH_SNAPSHOT_PATH`,
   `BACKUP_ENGINE_MAX_ATTEMPTS`, `HEALTH_*`) têm defaults seguros no código,
   mas revise o diff de `.env.example` entre a versão atual e a nova para
   decidir se algum precisa de um valor específico neste ambiente.
4. **Confirmar `APP_ENV=production` e `APP_DEBUG=false`** no `.env` real —
   isso não é reafirmado automaticamente pelo processo de upgrade.

## Procedimento

```bash
# 1. Backup (ver acima)
bash scripts/system-backup.sh

# 2. Atualizar o código (pull/checkout do commit desejado)
git pull   # ou o equivalente do seu fluxo de deploy

# 3. Reconstruir as imagens SE o Dockerfile mudou (composer.json/requirements.txt novos, etc.)
#    — se só código de app/engine mudou (bind mount), não é necessário.
docker compose build

# 4. Recriar os containers cuja configuração (compose.yml) mudou —
#    "restart" NÃO relê compose.yml, apenas reinicia com a config antiga.
#    "up -d" recria o que precisar e deixa o resto intocado.
docker compose up -d

# 5. Aplicar migrations pendentes
docker compose exec app php artisan migrate:status   # revisar antes
docker compose exec app php artisan migrate --force

# 6. Verificar saúde
docker compose exec app php artisan system:recovery-check
docker compose exec app php artisan engine:health
```

## Por que `up -d`, não `restart`

Lição registrada durante o STABILIZATION-1: `docker compose restart <serviço>`
reinicia o container com a configuração (env vars, volumes) **com a qual ele
foi criado**, ignorando mudanças feitas depois no `compose.yml`. Uma fase que
adiciona um volume ou variável de ambiente novos (como o ENGINE-3 fez com
`engine-health`/`BACKUP_ENGINE_HEALTH_SNAPSHOT_PATH`) só entra em vigor com
`docker compose up -d`, que recria o container quando sua config mudou.
`restart` continua correto para "só preciso que o processo releia o código
em disco" (bind mounts), mas não para mudanças de `compose.yml`.

## Rollback

Se o upgrade falhar de forma irrecuperável rapidamente:

1. `docker compose down` (não remove volumes).
2. `git checkout <commit-anterior>`.
3. Se uma migration nova já foi aplicada e precisa ser desfeita:
   `docker compose exec app php artisan migrate:rollback --step=1 --force`
   (revise `down()` da migration específica antes — nem toda migration desta
   fase precisa ser revertida se o rollback é só de código).
4. `docker compose up -d`.
5. Se a migration já tiver corrompido dados de forma não reversível por
   `down()`, restaurar o dump gerado no passo 1 do upgrade
   (ver [docs/DISASTER_RECOVERY.md](DISASTER_RECOVERY.md), passo 3).

Nunca restaurar um dump de banco mais novo que o código que vai rodar sobre
ele (schema à frente do código causa erros de coluna/tabela inexistente do
ponto de vista do código antigo).

## O que este processo garante e o que não garante

Garante: nenhuma migration aplicada sem revisão prévia do `migrate:status`,
backup verificável antes de qualquer mudança de schema, verificação de saúde
pós-upgrade antes de considerar concluído.

Não garante (fora de escopo desta fase): zero-downtime, upgrade automático
multi-nó, rollback automático de schema com perda de dados zero garantida se
a nova migration já rodou em produção com dados reais incompatíveis com o
schema antigo.
