# Wiki do Backup Manager

O Backup Manager cadastra equipamentos, recebe ou coleta arquivos de configuração, valida os backups, guarda artefatos e acompanha falhas. O painel web é a interface de operação. A [API de integração v2](API_REFERENCE_V2.md) oferece consultas de leitura para painéis externos e automações.

## Fluxo principal

1. **Instalação e acesso:** siga o [README](../README.md) para instalar, concluir a primeira troca de senha e configurar HTTPS.
2. **Locais e equipamentos:** cadastre um local, depois o equipamento com fabricante, modelo e método de acesso. O cadastro identifica o equipamento nos relatórios e alertas.
3. **Credenciais e contas de recebimento:** para coleta ativa, cadastre uma credencial. Para envio pelo equipamento, configure uma conta FTP e libere as origens de rede necessárias. O painel guarda segredos; a API retorna apenas metadados.
4. **Política e associação:** escolha método, agenda, tipo de artefato e retenção na política. Associe a política ao equipamento, informando a credencial quando o método exigir.
5. **Backup:** a engine executa coletas agendadas ou manuais. Em envio FTP, o equipamento transfere o arquivo, que passa por validação e processamento antes de se tornar um artefato disponível.
6. **Acompanhamento:** use saúde dos backups, execuções, recebimentos FTP e notificações para identificar a etapa em que houve falha. A auditoria registra operações administrativas.
7. **Recuperação e atualização:** preserve a chave da instância, banco e arquivos conforme [recuperação](DISASTER_RECOVERY.md). Siga o procedimento de [atualização](UPGRADE.md) ao instalar releases.

## Guias práticos

- [Configuração e validação por fabricante](WIKI_EQUIPAMENTOS.md): ZTE, Huawei OLT, Huawei VRP, MikroTik, VSOL, A10 e Hillstone.
- [Controle de origens FTP](FTP_ACCESS_CONTROL.md): rede autorizada e aplicação do firewall.
- [SSH Pull com NAT](SSH_NAT.md): diagnóstico de timeout, ACL de origem e exceção específica de NAT.
- [API v2: autenticação, rotas, filtros, exemplos e erros](API_REFERENCE_V2.md).
- [Hermes Agent: integração de leitura e validação](HERMES_INTEGRATION.md).
- [API v1: contrato legado](API_INTEGRATION_V1.md).
- [Saúde da engine](ENGINE_HEALTH.md).
- [Exclusão completa de equipamento e espaço dos backups](DEVICE_PURGE.md).
- [Sugestões de modelos por fabricante e tipo](MODEL_CATALOG.md).
- [Recuperação](DISASTER_RECOVERY.md) e [atualização](UPGRADE.md).

## Leitura externa dos fluxos

A API v2 cobre inventário, políticas, associações, execuções, recebimentos FTP, artefatos, saúde detalhada e relatórios de falhas. Um token administrativo separado dá acesso a uma visão reduzida de usuários, permissões, auditoria, notificações, tokens e configurações. Um terceiro escopo permite baixar arquivos de backup após verificação de integridade. A API não permite cadastrar equipamentos, iniciar backup ou mudar configurações. Consulte a referência para os campos exatos, o mapa de cobertura e os exemplos de chamadas.
