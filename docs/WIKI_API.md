# Wiki da API de integração

A API permite que outro sistema **consulte** os dados do Backup Manager por HTTPS. Ela não cadastra equipamentos, não executa backups e não altera configurações. A versão v2 é a indicada para novas integrações; a v1 continua disponível para consumidores antigos.

## Ativação no painel

1. Entre como administrador em **Configurações → API de integração**.
2. Informe o IPv4 ou bloco CIDR de origem do sistema que fará as consultas. Use a faixa mais restrita possível. Se a lista estiver vazia, nenhuma origem acessa a API.
3. Em **Tokens de integração**, informe um nome e clique em **Criar token de leitura**.
4. Copie o token exibido. Ele aparece uma única vez. O novo token é permanente e permite **todas as consultas da API**, inclusive informações administrativas e download dos arquivos de backup.
5. Marque **Ativar API de integração** e salve a configuração.

Se um token for perdido, crie outro e revogue ou exclua o antigo. Revogar interrompe o acesso imediatamente; excluir também remove o registro do token. Tokens emitidos anteriormente mantêm suas permissões e seus prazos originais.

## Como fazer uma consulta

Envie o token no cabeçalho `Authorization: Bearer` de uma requisição HTTPS. Por exemplo:

```bash
curl --fail-with-body --silent --show-error \
  --header 'Authorization: Bearer SEU_TOKEN_AQUI' \
  --header 'Accept: application/json' \
  'https://backup.exemplo.com:8443/api/v2/capabilities'
```

Configure o token em um cofre de segredos ou variável protegida do sistema consumidor. Não o inclua na URL, no código-fonte ou nos logs. O Backup Manager armazena somente o hash do token. A API também exige HTTPS e IP de origem permitido; sem esses requisitos a requisição é recusada. Mantenha a restrição no firewall ou proxy de borda.

## O que a API oferece

Todos os caminhos abaixo usam `GET` e começam com `/api/v2`. As rotas de lista aceitam `page` e `per_page` (1 a 100, padrão 25).

| Área | Rotas | Utilidade |
| --- | --- | --- |
| Capacidades e saúde | `/capabilities`, `/health`, `/system-health` | Descobrir recursos disponíveis e verificar o estado do serviço e de seus componentes. |
| Resumo e relatórios | `/summary`, `/reports/summary`, `/reports/failures` | Contagens para painéis externos e histórico de falhas. |
| Saúde dos equipamentos | `/backup-health`, `/device-health` | Identificar backups atrasados, equipamentos em atenção e datas das últimas cópias. |
| Inventário | `/sites`, `/devices`, `/devices/{id}` | Consultar locais e equipamentos cadastrados. |
| Credenciais e políticas | `/credentials`, `/policies`, `/associations` | Consultar metadados das credenciais, regras de backup e vínculos. Senhas e segredos não são retornados. |
| FTP | `/ftp/accounts`, `/ftp/receipts`, `/ftp/integrations` | Acompanhar contas, arquivos recebidos e integração das OLTs. |
| Execuções | `/executions`, `/executions/{id}` | Consultar o andamento e o resultado de cada backup. |
| Arquivos de backup | `/artifacts`, `/artifacts/{id}`, `/artifacts/{id}/download` | Consultar metadados e baixar um arquivo disponível e verificado. O download pode conter dados sensíveis do equipamento. |
| Administração | `/admin/users`, `/admin/users/{id}`, `/admin/audit`, `/admin/alerts`, `/admin/notifications`, `/admin/notifications/deliveries`, `/admin/telegram/backup-copies`, `/admin/tokens`, `/admin/settings` | Consultar usuários, auditoria, alertas, notificações, tokens e metadados de configuração. |

A API v1 permanece em `/api/v1` com `/health`, `/summary`, `/devices`, `/backups/recent` e `/failures`.

## Respostas, limites e segurança

- Uma consulta individual retorna `{"data": {...}}`; uma lista retorna `data`, `links` e `meta` para paginação.
- Filtros variam conforme a rota. Datas de filtro usam `AAAA-MM-DD`; as respostas de data usam ISO 8601 com fuso.
- A API limita chamadas por IP e por token. O download tem um limite adicional. Respostas `429` indicam que o consumidor deve esperar antes de tentar novamente.
- O token novo tem escopo `read_all` e não expira. Ele **não** dá permissão para criar, editar ou excluir dados pela API; as rotas são somente de leitura.
- O acesso completo inclui download de backups. Trate o token como segredo de alto impacto e restrinja o IP permitido ao sistema consumidor.
- A API não retorna `APP_KEY`, senhas de credenciais/FTP, token do Telegram, caminhos internos ou metadados livres de auditoria. O arquivo baixado pode conter senhas e configurações do equipamento.
- Os tokens antigos `read`, `read_extended`, `read_admin` e `read_artifacts` continuam funcionando com os limites originais.

Para o contrato exato de cada rota, filtros e campos retornados, consulte a [referência completa da API v2](API_REFERENCE_V2.md) e a [referência da API v1](API_INTEGRATION_V1.md).
