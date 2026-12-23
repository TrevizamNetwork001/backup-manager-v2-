# API de integração v2 — referência de leitura

Esta é a referência da API REST do Backup Manager. A API consulta o mesmo banco usado pelo painel; nenhuma rota v2 cria, altera ou exclui dados. O conteúdo dos backups só pode ser baixado com um token específico para arquivos. A [API v1](API_INTEGRATION_V1.md) continua disponível para integrações existentes.

## Começar

1. No painel, abra **Configurações → API de integração** com uma conta administradora.
2. Cadastre o IPv4 ou CIDR do servidor consumidor. Use a menor faixa necessária. A lista vazia bloqueia todas as origens.
3. Crie um token de integração. Os novos tokens não expiram e recebem acesso completo de leitura (`read_all`), inclusive às rotas administrativas e ao download de arquivos de backup.
4. Copie o token exibido uma única vez para um cofre de segredos. Ative a API. Guarde o token fora do código, de URLs e de logs. Ele continua válido até ser revogado ou excluído.
5. Faça uma chamada HTTPS a partir de um IP autorizado:

```bash
export BM_API_TOKEN='cole-o-token-aqui'
curl --fail-with-body --silent --show-error \
  --header "Authorization: Bearer $BM_API_TOKEN" \
  --header 'Accept: application/json' \
  'https://backup.exemplo.com:8443/api/v2/capabilities'
```

Use um certificado TLS confiável no cliente. Nunca use `curl -k` na integração. Tokens antigos `bmiv1_` têm escopo `read` e não abrem a v2. Tokens v2 começam com `bmiv2_`; o banco guarda apenas o hash. A revogação no painel tem efeito na chamada seguinte.

## Segurança e escopos

| Escopo | Acesso |
| --- | --- |
| `read_all` | Todas as consultas v1 e v2, inclusive `/admin` e download dos backups disponíveis. É o escopo dos novos tokens criados no painel. |
| `read` | Token antigo: somente `/api/v1/*`. |
| `read_extended` | Token antigo: consultas v2, exceto `/admin` e downloads; também aceita v1. |
| `read_admin` | Token antigo: consultas v2, inclusive `/admin`, sem downloads; também aceita v1. |
| `read_artifacts` | Token antigo: consultas operacionais v2, downloads e v1; não abre `/admin`. |

Os escopos antigos permanecem nos tokens já emitidos. O cadastro pelo painel emite somente `read_all`.

Todas as rotas exigem `Authorization: Bearer`, HTTPS, API ativada e IP autorizado. Sessão web não substitui o token. O limite é 30 chamadas por minuto por IP e 120 por minuto por token. As respostas usam `Cache-Control: private, no-store`. A auditoria registra rota, resultado, IP e ID do token, sem registrar o valor do token nem o corpo. Restrinja também a origem no firewall/proxy de borda e proteja o cofre onde o token foi salvo.

As respostas JSON retornam apenas campos selecionados explicitamente. Não são expostos nelas: senhas e usuários de credenciais/FTP, `APP_KEY`, bot do Telegram, endereços de gestão, IPs permitidos, notas livres, mensagens de erro livres, metadados brutos da auditoria, caminhos, nomes originais, hashes nem conteúdo de arquivos de backup. O download com `read_all` ou token antigo `read_artifacts` entrega os bytes do arquivo, que podem conter senhas e configurações sensíveis. Proteja o token em um cofre e restrinja o IP de origem. Nomes de equipamentos, locais e contagens também são dados operacionais.

## Convenções

- Base: `/api/v2`. Todas as rotas usam `GET` e JSON. `POST`, `PUT`, `PATCH` e `DELETE` não fazem parte desta API.
- Resposta única: `{"data": {...}}`. Listas: `{"data": [...], "links": {...}, "meta": {...}}`.
- Listas usam `page` a partir de 1 e `per_page` de 1 a 100 (padrão 25). `meta` contém `current_page`, `per_page`, `total`, `last_page`. `links` contém `first`, `last`, `prev`, `next`; links incluem apenas filtros validados, nunca parâmetros arbitrários da URL.
- Filtros `is_active` aceitam `0` ou `1`; datas de filtro usam `AAAA-MM-DD`. Horários de resposta são ISO 8601 com fuso. Campos sem valor são `null`.
- IDs são inteiros internos. O cliente deve usar `id` para relacionar recursos, sem assumir continuidade da sequência.

Exemplo de lista:

```json
{
  "data": [{"id": 12, "site_id": 3, "name": "OLT-Centro", "vendor": "Huawei", "platform": "olt", "device_kind": "olt", "device_function": null, "model": null, "is_active": 1, "expected_ftp_interval_hours": 24, "created_at": "2026-12-05T10:00:00+00:00"}],
  "links": {"first": "https://backup.exemplo.com/api/v2/devices?page=1", "last": "https://backup.exemplo.com/api/v2/devices?page=1", "prev": null, "next": null},
  "meta": {"current_page": 1, "per_page": 25, "total": 1, "last_page": 1}
}
```

Booleanos vindos de tabelas podem aparecer como `0`/`1`; normalize no consumidor. O exemplo é ilustrativo, não representa uma instalação real.

## Rotas operacionais

| GET | O que retorna | Filtros além de `page`, `per_page` |
| --- | --- | --- |
| `/capabilities` | Versão, métodos, módulos e caminho da documentação. | Nenhum. |
| `/health` | Estado geral do serviço (`status`, `checked_at`). | Nenhum. |
| `/system-health` | Estado geral e resultado de cada verificação (`check`, `status`, `code`, `checked_at`); sem metadados de diagnóstico interno. | Nenhum. |
| `/summary` | Contagens gerais, saúde dos equipamentos e backups de hoje; contrato da v1. | Nenhum. |
| `/backup-health` | `counts` por estado, `problem_devices`, `problem_devices_total` e horário de geração. | Nenhum. |
| `/device-health` | Saúde detalhada de cada equipamento ativo, com método, políticas, datas, sequência de falhas e motivo. | `site_id`, `status`. |
| `/reports/summary` | Contagens de locais, equipamentos, políticas e FTP ativos, artefatos disponíveis, execuções com sucesso/falha nas últimas 24 h. | Nenhum. |
| `/reports/failures` | Agrupamento por código de erro (`by_error_code`, até 50) e por equipamento (`by_device`, até 20), usando a mesma consulta do relatório do painel. | `period` (`today`, `7d`, `30d`, `90d`, `custom`), `date_from`, `date_to` para `custom`, `site_id`, `vendor`. |
| `/sites` | Lista de locais. | `is_active`. |
| `/sites/{id}` | Um local. | Nenhum. |
| `/devices` | Lista de equipamentos. | `site_id`, `vendor`, `is_active`. |
| `/devices/{id}` | Um equipamento. | Nenhum. |
| `/credentials` | Metadados das credenciais, sem usuário ou segredo. | `device_id`. |
| `/ftp/accounts` | Metadados das contas FTP, sem usuário ou senha. | `device_id`. |
| `/ftp/receipts` | Recebimentos FTP e resultado da validação. | `ftp_account_id`, `status`. |
| `/ftp/integrations` | Estado da configuração das OLTs FTP por IDs e datas de confirmação; sem IPs ou senha. | `device_id`. |
| `/policies` | Políticas de backup e agendamento. | `method`, `is_active`. |
| `/associations` | Associação entre equipamento, política e credencial por ID. | `device_id`, `backup_policy_id`. |
| `/executions` | Execuções, incluindo status e código de erro. | `device_id`, `backup_policy_id`, `status`, `date_from`, `date_to`. |
| `/executions/{id}` | Uma execução. | Nenhum. |
| `/artifacts` | Metadados dos artefatos, sem acesso ao arquivo. | `device_id`, `status`. |
| `/artifacts/{id}` | Um artefato. | Nenhum. |
| `/artifacts/{id}/download` | Arquivo original verificado, como anexo binário. Exige `read_all` ou token antigo `read_artifacts`; respostas de erro não revelam caminho nem conteúdo. | Nenhum. |

### Campos dos recursos

| Recurso | Campos em cada item |
| --- | --- |
| `sites` | `id`, `name`, `code`, `location`, `is_active`, `created_at` |
| `devices` | `id`, `site_id`, `name`, `vendor`, `platform`, `device_kind`, `device_function`, `model`, `is_active`, `expected_ftp_interval_hours`, `created_at` |
| `credentials` | `id`, `device_id`, `name`, `type`, `port`, `is_active`, `created_at` |
| `ftp/accounts` | `id`, `device_id`, `purpose`, `is_active`, `provisioned_at`, `mikrotik_setup_status`, `mikrotik_schedule_time`, `created_at` |
| `ftp/receipts` | `id`, `ftp_account_id`, `size_bytes`, `status`, `error_code`, `received_at` |
| `ftp/integrations` | `id`, `device_id`, `test_association_id`, `test_execution_id`, `olt_confirmed_at`, `account_updated_at`, `created_at` |
| `policies` | `id`, `name`, `method`, `artifact_mode`, `schedule_type`, `schedule_time`, `schedule_weekday`, `retention_days`, `retention_count`, `is_active`, `archived_at`, `created_at` |
| `associations` | `id`, `device_id`, `backup_policy_id`, `credential_id`, `is_active`, `archived_at`, `created_at` |
| `executions` | `id`, `device_id`, `backup_policy_id`, `device_backup_policy_id`, `origin`, `status`, `attempt`, `max_attempts`, `error_code`, `scheduled_for`, `started_at`, `finished_at`, `created_at` |
| `artifacts` | `id`, `device_id`, `backup_policy_id`, `backup_execution_id`, `type`, `status`, `size_bytes`, `validated_at`, `created_at` |

`/backup-health` reaproveita a classificação do painel: cada problema traz `device_id`, `name`, `status`, `reason` e `last_ftp_success_at`. `/summary` conserva o [contrato v1](API_INTEGRATION_V1.md#contratos). `status` e `error_code` são identificadores estáveis para automação; apresente textos próprios no cliente se necessário.

`/device-health` retorna `device_id`, `name`, `site_id`, `vendor`, `model`, `method`, `methods`, `policy_name`, `policy_names`, `has_policy`, `last_backup_at`, `last_success_at`, `last_ftp_success_at`, `last_failure_at`, `latest_artifact_size`, `consecutive_failures`, `status` e `reason`. Ao contrário de `/backup-health`, inclui equipamentos saudáveis e usa paginação.

## Rotas administrativas

Estas rotas aceitam `read_all` e tokens antigos `read_admin`. Elas retornam apenas os campos documentados.

| GET | Campos retornados |
| --- | --- |
| `/admin/users` | `id`, `name`, `role`, `is_active`, `created_at`. Sem e-mail, senha ou permissões privadas. |
| `/admin/users/{id}` | Mesmos dados do usuário mais `operator_permissions` (lista de permissões do operador); sem e-mail, senha ou sessões. |
| `/admin/audit` | `id`, `actor_user_id`, `action`, `resource_type`, `result`, `created_at`. Sem IP, metadados ou rótulo livre. |
| `/admin/alerts` | `condition_key`, `active`, `last_notified_at`, `updated_at`. Sem mensagens do Telegram. |
| `/admin/notifications` | Opções de agendamento/manutenção e contagens de entregas e cópias; sem token do bot, Chat ID ou corpo das mensagens. |
| `/admin/notifications/deliveries` | `id`, `kind`, `severity`, `status`, `attempts`, `next_attempt_at`, `sent_at`, `created_at`; sem título, corpo ou erro livre. |
| `/admin/telegram/backup-copies` | `id`, `backup_artifact_id`, `status`, `attempts`, `sent_at`, `bytes`, `error_code`, `created_at`; sem o arquivo enviado. |
| `/admin/tokens` | `id`, `name`, `scope`, `expires_at` (nulo para token sem expiração), `revoked_at`, `created_at`; sem o valor ou hash do token. |
| `/admin/settings` | `timezone`, `retention_enabled`, `ftp_acl_revision`, `ftp_acl_applied_revision`, `integration_api_enabled`. Sem chaves ou listas de IP. |

As listas aceitam `page` e `per_page`. As rotas `/admin/settings`, `/admin/notifications` e `/admin/users/{id}` retornam um único objeto.

## Cobertura de leitura do painel

| Área do painel | Consultas da API |
| --- | --- |
| Visão geral e gráficos | `/summary`, `/reports/summary`, `/executions` com filtros de data. O gráfico pode ser montado com as execuções. |
| Saúde dos backups e diagnóstico | `/backup-health`, `/device-health`, `/health`, `/system-health`. |
| Inventário e configuração de backup | `/sites`, `/devices`, `/credentials`, `/policies`, `/associations`. |
| FTP e OLT | `/ftp/accounts`, `/ftp/receipts`, `/ftp/integrations`. |
| Histórico e relatórios | `/executions`, `/artifacts`, `/reports/failures`, `/reports/summary`; com `read_all` ou token antigo `read_artifacts`, `/artifacts/{id}/download`. |
| Usuários e permissões | `/admin/users`, `/admin/users/{id}`. |
| Auditoria, alertas e Telegram | `/admin/audit`, `/admin/alerts`, `/admin/notifications`, `/admin/notifications/deliveries`, `/admin/telegram/backup-copies`. |
| Configurações e tokens | `/admin/settings`, `/admin/tokens`. |

O painel também tem ações e visualizações sensíveis, como revelar segredos, mostrar configurações armazenadas, comparar versões por conteúdo e consultar IPs/caminhos internos. Elas não fazem parte deste contrato. O download de backups é a exceção explícita e exige `read_all` ou token antigo `read_artifacts`.

### Download de um backup

O download usa apenas `GET /api/v2/artifacts/{id}/download` e um token `read_all` ou token antigo `read_artifacts`. O servidor verifica que o artefato está disponível, confere caminho, tipo, tamanho e SHA-256 antes de responder. Arquivo ausente, excluído ou alterado retorna `404`. O nome enviado é `backup-{id}.{extensão}`, sem expor o nome original nem o caminho interno. A resposta usa `Content-Type: application/octet-stream`, `Content-Disposition: attachment`, `Cache-Control: private, no-store` e `X-Content-Type-Options: nosniff`. A verificação lê o arquivo para calcular o hash; em arquivos grandes, o início da transferência pode demorar. Há um limite adicional de 10 downloads por minuto por token.

```bash
export BM_FILE_TOKEN='cole-o-token-aqui'
curl --fail-with-body --silent --show-error \
  --header "Authorization: Bearer $BM_FILE_TOKEN" \
  --header 'Accept: application/octet-stream' \
  --output backup-123.cfg \
  'https://backup.exemplo.com:8443/api/v2/artifacts/123/download'
```

Escolha o `id` pela lista `/api/v2/artifacts?device_id=12&status=available`. Não registre o corpo da resposta em logs, nem envie o token em URL. Use `/admin/tokens` para acompanhar o escopo e a validade sem revelar valores; revogue ou exclua o token no painel quando a integração deixar de precisar dele. A exclusão remove permanentemente o registro do token, mas preserva os eventos de auditoria.

## Exemplos de fluxos

**Consultar falha de backup de um equipamento:** obtenha o `id` em `/devices?site_id=3`; consulte `/backup-health` para a classificação; liste `/executions?device_id=12&status=failed&per_page=20`; verifique `error_code` e `finished_at`; compare com `/ftp/receipts?ftp_account_id=7` se o método da política for FTP.

**Inventário e política aplicada:** `/sites` → `/devices?site_id=3` → `/associations?device_id=12` → `/policies`. `credential_id` identifica a credencial cadastrada; `/credentials?device_id=12` fornece apenas metadados.

**Relatório periódico:** consulte `/reports/summary`, depois percorra as páginas de `/executions` com `date_from` e `date_to`. Use o campo `links.next` até ele ser `null`; defina um `per_page` moderado para não atingir o limite de chamadas.

## Erros e operação

| HTTP | Significado |
| --- | --- |
| `401` | Token ausente, inválido, expirado ou revogado (`unauthorized`). |
| `403` | HTTPS obrigatório, IP fora da lista ou escopo insuficiente (`https_required`, `ip_not_allowed`, `forbidden`). |
| `404` | API desativada ou ID de recurso inexistente. |
| `405` | Método HTTP não disponível. |
| `422` | Paginação ou filtro inválido. |
| `429` | Limite de chamadas atingido; aguarde antes de repetir. |

Para `401`/`403`, o formato é `{"error":{"code":"forbidden","message":"Escopo insuficiente."}}`. Não use token em parâmetros da URL para diagnosticar falhas. Se o painel estiver acessível e a API retornar `404`, confira primeiro o interruptor de ativação e a lista de IPs. Ao trocar o consumidor, crie um novo token, valide a integração e revogue o antigo no painel.
