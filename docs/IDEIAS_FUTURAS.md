# Ideias futuras

Esta página reúne funcionalidades que ainda precisam de implementação na V2. Estado conferido em 23/12/2026 no código do projeto. A presença de uma função na V1 não significa que ela esteja disponível na V2.

| Ideia pendente | O que já existe na V2 | O que falta |
| --- | --- | --- |
| Lixeira com restauração de backups | Retenção com prévia e proteção do último backup válido | Estado intermediário, prazo para restaurar e recuperação do arquivo |
| Exportar/importar cadastros da instância | Relatórios em CSV e PDF e restauração integral dos dados do painel por cópia `.bmdb` | Pacote seletivo de cadastros, prévia e importação validada |
| MikroTik `.backup` binário | SSH Pull e FTP Push de export textual `.rsc`, com script e agendamento instalados pelo painel | Recebimento, validação e restauração do formato binário |
| Arquivar equipamentos | Equipamentos ativos/inativos; políticas e associações já podem ser arquivadas | Terceiro estado para equipamentos e filtro para consultar arquivados |
| Telegram: resumo executivo e destinos por equipamento | Alertas, normalizações, resumos diário/semanal e cópia de backups para um destino próprio | Resumo executivo, múltiplos destinos/tópicos por equipamento e aviso textual opcional de backup concluído |

## Cópia externa — MEGA implementado

Desde a v2.6.105, **Configurações → Backup na nuvem · MEGA** permite conectar uma conta e escolher separadamente a cópia dos backups dos equipamentos e dos dados cadastrados no painel. As cópias são compactadas e criptografadas antes do envio; os arquivos dos equipamentos ficam organizados por pasta principal, equipamento e data. O painel mostra progresso, espaço usado e livre, falhas e opções de nova tentativa. O envio ao MEGA não substitui o armazenamento local.

Com a cópia dos dados do painel ativada, o sistema envia uma cópia inicial e outra após alterações relevantes, agrupadas por alguns minutos; a passagem do tempo sem mudanças não cria uma cópia diária. A exclusão automática no MEGA é opcional e protege a cópia verificada mais recente de cada equipamento e do sistema. Para recuperar os dados cadastrados, baixe a cópia `.bmdb` e use **Configurações → Restaurar dados do sistema** com a `APP_KEY` da instalação original. Os arquivos de backup dos equipamentos devem ser recuperados separadamente. Consulte [recuperação de desastres](DISASTER_RECOVERY.md).

A integração OneDrive permanece suspensa e desativada por padrão; não é necessária para usar o MEGA. Consulte [a decisão de suspensão](ONEDRIVE_SYSTEM_BACKUP.md).

## Exportação e importação de cadastros

A V1 exporta um JSON administrativo sem segredos em `backup_manager/settings_center.py`. A V2 ainda não tem um pacote seletivo equivalente. Relatórios CSV/PDF e a restauração integral por cópia `.bmdb` atendem finalidades diferentes.

Definir um formato versionado com fuso, sites/POPs, equipamentos, políticas, associações e outros cadastros necessários. O arquivo deve declarar o que foi omitido. Não incluir senhas, credenciais, tokens, chaves, hashes de usuários, sessões, certificados, conteúdo dos backups, artefatos ou caminhos internos de armazenamento.

Antes de aplicar uma importação, validar formato, versão, referências e conflitos; mostrar uma prévia e registrar a operação em auditoria. Credenciais importadas sem segredos só podem operar depois de reconfiguradas. Testar ida e volta em base isolada e documentar recuperação antes de oferecer a função no painel.

**Retomar quando:** houver migração de servidor, reconstrução da instância ou necessidade de clonar cadastros entre instâncias.

## Lixeira de backups

A V1 implementa `available → trashed → deleted`, restauração dentro do prazo, simulação e auditoria em `backup_manager/lifecycle.py`. A V2 já mostra prévia da retenção e protege o último backup válido, mas não oferece restauração após a limpeza física. A proposta precisa ser adaptada a `BackupArtifact` e ao armazenamento da V2, sem copiar caminhos ou SQL da V1.

**Retomar quando:** a restauração durante um prazo de segurança se tornar necessária antes de ampliar a limpeza automática.

## MikroTik: arquivo binário `.backup`

A V2 já recebe export textual `.rsc` por FTP Push e oferece o botão **Integrar FTP no MikroTik**, que instala script e agendamento no RouterOS, testa o envio e ativa a agenda após confirmar o artefato. O fluxo também foi validado em equipamento real; consulte [o guia MikroTik](WIKI_MIKROTIK.md). O formato `.backup` binário ainda é recusado pela política.

A ampliação precisa definir criptografia, validação do arquivo, retenção e procedimento de restauração no dispositivo compatível. O export textual e o binário atendem necessidades distintas; a existência do fluxo `.rsc` não homologa `.backup`.

**Retomar quando:** houver necessidade operacional de restauração binária e um MikroTik de teste para validar o ciclo completo.

## Equipamentos arquivados

As políticas e suas associações já têm `archived_at` e saem das listas operacionais. Equipamentos ainda têm apenas ativo/inativo. Um estado arquivado para equipamentos permitiria ocultá-los da lista principal sem apagar execuções, artefatos ou auditoria; é necessário um filtro **Mostrar arquivados** e um caminho de desarquivamento.

Definir pré-condições, autorização, visibilidade em Equipamentos/Credenciais/FTP e efeito nas associações antes de implementar. Desativar um equipamento e arquivá-lo devem continuar sendo operações distintas.

**Retomar quando:** o volume de equipamentos inativos atrapalhar a navegação.

## Telegram: funções restantes

A V2 já envia alertas e normalizações, resumos diário e semanal e cópia de arquivos de backup para um chat/tópico configurável. Consulte [notificações](TELEGRAM_NOTIFICATIONS.md). Continuam como possibilidades: resumo executivo de atividade administrativa, múltiplos destinos/tópicos por equipamento ou grupo e aviso textual opcional para backup concluído.

Essas funções exigem regras claras de seleção, deduplicação, falha de entrega e autorização. A cópia de arquivos existente não equivale a destinos por equipamento.

## Outras preferências da V1

Nome da instalação, empresa, contato administrativo, formatos de data/hora e página inicial por preferência não foram trazidos como controles equivalentes para a V2. Considerar nome e contato se houver mais de uma instância; formatos e página inicial exigem aplicação consistente em todas as telas.

A gestão de domínio e certificado HTTPS pelo painel também permanece fora da V2. A implantação atual usa outra arquitetura de proxy e contêiner; qualquer controle pelo painel precisa especificar integração e reversão antes da implementação.
