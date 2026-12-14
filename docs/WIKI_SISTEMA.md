# Wiki do Backup Manager

Use esta página para escolher o tipo de procedimento. Instalar ou atualizar o servidor, configurar o painel e configurar um equipamento são tarefas diferentes; cada uma tem seu próprio guia.

## Instalação do sistema

- [Instalação nova com exemplos de preenchimento](INSTALL.md): VM, endereços, `setup.sh`, primeiro acesso e conferência dos serviços.
- [Atualização de uma instalação existente](UPGRADE.md): versão, preparação, aplicação e validação.
- [Recuperação da instância](DISASTER_RECOVERY.md): banco, chave da aplicação e arquivos de backup.

Os exemplos de instalação usam endereços reservados para documentação. Para um equipamento, use o guia do fabricante abaixo; a instalação não configura comandos na OLT ou no roteador.

## Configurações e administração

- [Origens permitidas no FTP](FTP_ACCESS_CONTROL.md): somente IPv4/CIDR IPv4 de quem envia ao servidor, após NAT.
- [Notificações Telegram](TELEGRAM_NOTIFICATIONS.md): alertas, resumos e cópia de arquivos.
- [Usuários e permissões](RBAC.md).
- [Relatórios](REPORTS.md).

## Equipamentos por fabricante

Comece pelo [índice de equipamentos](WIKI_EQUIPAMENTOS.md). Ele separa **OLTs** de **equipamentos de rede** e aponta para o guia do modelo e método escolhidos. Os comandos de uma família não devem ser aplicados a outra.

## Procedimentos de operação

- [Trocar um equipamento entre SSH Pull e FTP Push](FTP_SSH_METHOD_SWITCH.md): vínculos, histórico e validação do novo método.
- [Diagnosticar SSH Pull com NAT](SSH_NAT.md): origem observada na ACL do equipamento e teste de conectividade.
- [Saúde do motor](ENGINE_HEALTH.md) e [relatórios de backups](REPORTS.md).
- [Exclusão completa de equipamento](DEVICE_PURGE.md): procedimento e efeitos nos dados.

## Referências técnicas

- [API de integração v2](API_REFERENCE_V2.md): consultas de inventário, execuções, recebimentos, artefatos e saúde.
- [Integração Hermes](HERMES_INTEGRATION.md).
- [Catálogo de modelos](MODEL_CATALOG.md).
- [Histórico de homologação](FIELD_HOMOLOGATION.md).

O painel web é a interface de operação. Credenciais ficam no painel e não devem ser copiadas para páginas, tickets ou capturas.
