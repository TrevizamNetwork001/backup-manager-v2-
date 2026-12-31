# Checklist de produção — Backup Manager V2

## Código v2.6.141 — 31/12/2026
Alterações comuns em cadastros e configurações são agrupadas em uma cópia no horário escolhido em Configurações → Backup na nuvem, no máximo uma vez por dia e somente se houve mudança desde a última cópia verificada. Avatar isolado não dispara uma cópia. Mudanças em usuários/permissões, credenciais e tokens de API, ou exclusão de equipamento, antecipam o envio após cinco minutos de estabilidade. A cópia inicial e o botão manual continuam imediatos. Backups de equipamentos seguem seu fluxo independente.

A migration `2026_12_31_000001_track_mega_urgent_system_changes` adiciona duas colunas opcionais de assinaturas; não altera cópias existentes. Na primeira execução, o estado da assinatura anterior é ajustado sem envio extra quando os dados permanecem iguais. Antes de atualizar uma instalação, preservar APP_KEY e artefatos fora do servidor, gerar dump do banco e executar o preflight. Após atualizar, verificar `system:recovery-check`, `engine:health`, a tela do MEGA e a ausência de cópia extra por mudança isolada de avatar. Reverter o código para v2.6.140 preserva as colunas extras, mas restaura a regra anterior de cópia alguns minutos após qualquer alteração monitorada. Fotos de avatar armazenadas em arquivo não integram o dump criptografado do banco; somente os campos do cadastro são incluídos.

Homologação: PHPUnit completo em cópia isolada (708 testes, 5.287 asserções, um ignorado), Pint aprovado. No laboratório, dump prévio `system-backup-20261231080230.dump` (SHA-256 `5ec435a4f2b13d4a8bb41b6a5c9ebe49fe3de29b432b18c269b08a9268d9696b`) e migração aplicados; a assinatura anterior foi ajustada sem nova cópia do sistema. A verificação de recuperação retornou HEALTHY. A saúde geral ficou em atenção pela taxa de sucesso de 87,5% nas últimas 24h dos backups de equipamentos, sem relação identificada com esta mudança.

## Código v2.6.140 — 31/12/2026

As notificações de início e fim de lote MEGA passam a identificar os dados do painel e os equipamentos envolvidos; a mensagem de falha também identifica o conteúdo afetado. O lote das 07:10 informado pelo usuário era do tipo `system`, verificado, sem equipamento vinculado. A alteração é apenas de texto e consulta de metadados dos registros do lote; não envia cópia adicional, não altera backups armazenados nem exige migration. `MegaCloudBackupTest` passou em cópia isolada (21 testes, 115 asserções); a suíte completa passou (705 testes, 5.265 asserções, um teste ignorado); Pint passou. Validar no próximo lote real que as mensagens indiquem o conteúdo, sem disparar envio de teste com dados de cliente. Rollback para v2.6.139 restaura o texto anterior das notificações.

## Código v2.6.139 — 28/12/2026

Exclusão de equipamentos: a frase pode ser digitada durante a inspeção FTP; a página e a lista se atualizam até a conclusão. A nova opção **Apagar também do MEGA** é explícita e desmarcada por padrão. Ela se aplica somente às cópias verificadas do equipamento na conta MEGA conectada. Sem seleção, as cópias externas permanecem, inclusive as dos equipamentos excluídos antes desta versão. Se a opção for selecionada, a revogação FTP deve terminar antes da remoção remota. Falha no MEGA mantém a solicitação pendente, com erro registrado e nova tentativa pelo fluxo existente; conferir a pendência antes de executar rollback. O aviso Telegram de exclusão segue a categoria de equipamentos.

A migration `2026_12_28_141912_add_mega_options_to_device_purge_requests` adiciona `delete_mega_copies=false` e `mega_account_email` às solicitações pendentes. Antes de atualizar, preservar a `APP_KEY` e os arquivos de backup fora da VM, criar dump do banco e executar `update.sh --tag v2.6.139 --preflight`. Validar após a atualização: schema, `system:recovery-check`, `engine:health`, tela de exclusão, backups locais, recebimento FTP e configuração da API. A reversão de código para v2.6.138 preserva as colunas extras e os dados; não apagar cópias MEGA selecionadas por uma solicitação pendente durante a reversão. Em ambiente isolado, PHPUnit completo passou (705 testes, 5.260 asserções, um teste ignorado); Pint passou. A remoção remota foi exercitada com ponte MEGA simulada e arquivos sintéticos; nenhuma cópia real de cliente foi apagada no teste.

## Código v2.6.138 — 24/12/2026

Na ZTE C320, os backups de 22 e 23/12 diferiam somente em `timestamp_write: 00:29:58 12/22/2026` e `12/23/2026`. A comparação ignora esse horário gerado, mantendo os textos originais e as alterações reais visíveis. PHPUnit passou em cópia isolada (13 testes, 154 asserções) e Pint passou. Sem migração ou alteração dos backups. Rollback para v2.6.137 restaura a comparação anterior.

## Código v2.6.137 — 24/12/2026

Na ZTE C600, a linha gerada `++configsave` deixa de produzir falso positivo quando só a data muda; os textos originais continuam visíveis. Na ZTE C350M, o histórico não compara mais uma lista `patch.cfg` com a configuração `startrun.sav`; cada tipo fica em sua série, e o trio FTP completo abre a configuração principal. PHPUnit passou em cópia isolada (12 testes, 145 asserções) e Pint passou. Sem migração nem mudança dos backups armazenados. Rollback para v2.6.136 restaura a comparação anterior.

## Código v2.6.136 — 24/12/2026

Os artefatos ZTE C600 #174 e #193 do cliente são ZIPs íntegros que contêm `startrun_tmp.dat` textual UTF-8 de 873.341 bytes e um arquivo auxiliar. Seus hashes internos diferem; não há NUL nem outros caracteres de controle. A comparação agora lê somente esse `.dat` quando o equipamento é uma OLT ZTE. PHPUnit passou em cópia isolada (11 testes, 122 asserções) e Pint passou. Sem migração ou alteração dos backups. Rollback para v2.6.135 restaura o comportamento anterior da comparação.

## Código v2.6.135 — 24/12/2026

Os ZIPs Huawei VRP do switch S6730, artefatos #177 e #180 no cliente, passaram pela verificação de integridade e contêm um único `vrpcfg.cfg` UTF-8; cada configuração termina em um byte NUL. A leitura ignora somente esse byte final para exibir e comparar. Um NUL interno continua bloqueado. PHPUnit passou em cópia isolada (10 testes, 104 asserções) e Pint passou. Sem migração, alteração dos arquivos ou reconstrução de imagem Docker. Rollback para v2.6.134 restaura o comportamento anterior da comparação.

## Código v2.6.134 — 23/12/2026

Texto final aprovado para configurações iguais, com ou sem diferença em metadados de geração: “Sem alterações de configuração entre os backups”. Remove o parágrafo explicativo da v2.6.133. A v2.6.133 foi criada como tag, mas não foi promovida ao canal recomendado. Sem mudança na lógica de comparação, no banco ou nos backups. Validar Blade e `ConfigurationVersionsTest`; rollback para v2.6.132 restaura o texto anterior do canal.

## Código v2.6.133 — 23/12/2026

Reformula somente a explicação de configuração igual com horário de geração diferente. A regra de comparação da v2.6.132 permanece. Compilação Blade, `ConfigurationVersionsTest` (9 testes, 86 asserções) e Pint passaram em contêiner descartável. Sem migração nem alteração de backups. Rollback para v2.6.132 restaura o texto anterior.

## Código v2.6.132 — 23/12/2026

Corrige a leitura de arquivos textuais Huawei com nome `.zip`, preservando o suporte a ZIP verdadeiro com `.cfg` interno e a recusa de binários inválidos. O histórico textual exclui uploads FTP temporários. Na reavaliação dos nove pares antigos: cinco pares de texto são idênticos, dois têm diferenças de conteúdo e os dois pares ligados ao upload binário temporário deixam de interromper a sequência textual. O arquivo binário #958 não foi modificado. Os testes de configuração cobrem `.cfg`, `.txt`, ZIP real, texto com nome ZIP, ZIP binário inválido e exclusão do upload temporário. A suíte completa passou em cópia isolada: 698 testes, 5.138 asserções e um teste ignorado; Pint passou. Sem migração, alteração de backups ou imagens Docker. Rollback para v2.6.131 restaura a leitura anterior.

## Código v2.6.131 — 23/12/2026

Corrige o par FiberHome #1051/#1052, que diferia somente nos horários gerados pela OLT e na quebra de linha final. Normaliza esses detalhes apenas durante a comparação; os backups armazenados permanecem intactos. O par FiberHome #1141/#1160, que possui outras alterações, continua marcado como diferente. Os pares MikroTik #1188/#1206 e Huawei #882/#898 também mantêm seus resultados esperados. A auditoria completa está em [AUDIT_CONFIG_DIFF_2026-12-23.md](AUDIT_CONFIG_DIFF_2026-12-23.md). A suíte completa passou em cópia isolada: 697 testes, 5.130 asserções e um teste ignorado; Pint passou. Sem migração ou imagens novas. Rollback para v2.6.130 restaura o comportamento anterior da comparação FiberHome.

## Código v2.6.130 — 23/12/2026

Corrige o falso positivo de diferença no export MikroTik quando apenas a data e a hora do primeiro cabeçalho mudam. No laboratório, os artefatos #1188 e #1206 tinham tamanho igual e uma única linha diferente: o horário do cabeçalho; a configuração não mudou. A comparação normaliza somente esse horário para calcular o diff, preservando os arquivos originais, a versão do RouterOS e as demais linhas. A suíte completa passou em cópia isolada: 696 testes, 5.125 asserções e um teste ignorado; o teste específico para horário e versão do RouterOS e Pint passaram. Sem migração, alteração de backup ou imagens Docker. Rollback para v2.6.129 restaura o comportamento anterior da comparação.

## Código v2.6.129 — 23/12/2026

Revisão da tela de versões aprovada no laboratório. Mostra dois backups textuais lado a lado para qualquer fabricante, com datas e diferenças em uma terceira seção. O histórico fica em uma grade compacta acima da comparação. Para OLTs com `.dat` binário, a rota abre o texto recente do mesmo equipamento e política quando disponível. A permissão de download, a validação de integridade e o limite de 2 MiB por texto continuam exigidos. Sem migração, alteração de dados ou imagens Docker. A suíte PHPUnit passou em cópia isolada: 695 testes, 5.117 asserções e um teste ignorado; Pint passou. O caso real #1209 → #1203 → #1185 foi verificado sem expor o conteúdo. Conferir a saúde do laboratório e o canal público antes de recomendar a release. O rollback para v2.6.128 restaura o layout anterior sem migração reversa.

## Código v2.6.128 — 23/12/2026

Corrige o histórico de configurações Huawei quando a mesma política recebe `DB_*.dat` e `CONFIGURATION_*.txt`. O `.dat` é binário; o artefato #1209 foi verificado no laboratório, com assinatura `DBv2`, bytes nulos e conteúdo não UTF-8. O arquivo textual #1203 é comparável com o textual #1185. A interface separa os dois históricos e oferece, no `.dat`, um atalho para o histórico textual. Teste com arquivos sintéticos: `ConfigurationVersionsTest` passou (5 testes, 47 asserções). Sem migração, alteração de backups ou reconstrução de imagens Docker. Reverter para v2.6.127 restaura apenas o comportamento anterior da página.

## Código v2.6.127 — 23/12/2026

Inclui as melhorias de tokens da API, sua wiki, a comparação visual de configurações SSH/FTP e o texto da notificação de retenção local. A criação de tokens concede leitura completa e duração permanente; os tokens anteriores preservam seu escopo e vencimento. A comparação continua usando os backups existentes, sem regravar arquivos. Sem migração de banco nem alteração de imagens Docker. A suíte PHPUnit passou em contêiner descartável com fixtures sintéticas: 693 testes, 5.087 asserções e um teste ignorado. Validar Pint, o pré-teste do atualizador, a página de versões, a criação e revogação de tokens, e a saúde do laboratório. Após backup do banco e confirmação da custódia da APP_KEY e dos artefatos, atualizar a homologação; avançar o canal `--latest` somente após a validação. O rollback para v2.6.126 restaura o código anterior sem migração reversa; tokens permanentes criados nesta versão devem ser revogados manualmente se essa política de acesso não for mais desejada.

## Código v2.6.126 — 22/12/2026

Atualização visual do formulário de permissões do Operador. Cada permissão mostra uma descrição e um controle visual em linha; os grupos e o envio pelo botão Salvar permanecem. A autorização no servidor, o banco e os backups não mudam. A view Blade compilou e os 26 testes de usuários passaram, com 139 asserções, em cópia isolada. Validar o cadastro e a edição no laboratório; o rollback para v2.6.125 restaura o visual anterior sem migração reversa.

## Código v2.6.125 — 18/12/2026

Correção responsiva do dashboard: os rótulos de status de equipamento permanecem em uma linha e a legenda fica abaixo do gráfico circular quando o painel não comporta as duas colunas. A v2.6.124 foi publicada como tag, mas ainda não entrou no canal recomendado durante esta validação. A v2.6.125 inclui a revisão de interface e a regra de oito caracteres da v2.6.124. Sem migration, alteração de dados ou imagens Docker. Validar o bloco nos dois notebooks e a saúde do laboratório antes de avançar `latest.json`.

## Código v2.6.124 — 18/12/2026

Revisão visual aprovada em homologação nas páginas de equipamentos, credenciais, políticas, usuários, sites, relatórios, execuções e detalhes de artefatos. A redefinição de senha por administrador usa mínimo de oito caracteres, com letra, número e caractere especial, como no cadastro. Não há migration nem alteração dos backups. A suíte completa passou em contêiner descartável com HTTPS e fixtures sintéticas: 692 testes, 5.072 asserções, um teste ignorado; Pint passou. Verificar a interface e a saúde do laboratório após a troca de tag. O rollback para v2.6.123 restaura o código anterior sem migração reversa.

## Código v2.6.123 — 18/12/2026

Adiciona os ícones A10 Networks e Intelbras à identificação visual dos fabricantes na tabela de artefatos. Os arquivos locais foram obtidos dos favicons oficiais e convertidos para PNG sem mudar os pixels. Datacom continua com a sigla DC porque o favicon com o nome completo é ilegível nesse tamanho. Sem migration, mudança de dados ou reconstrução de imagens Docker. Validar a página de artefatos e as respostas dos arquivos estáticos no laboratório. O rollback para v2.6.122 restaura as siglas A10 e IN.

## Código v2.6.122 — 18/12/2026

Atualização de segurança de Laravel, Symfony, Guzzle, PHP e pacotes das imagens, além de limite de login por conta para reduzir tentativas distribuídas. MFA não foi incluído. A construção das imagens passa a buscar atualizações das bases; por isso, a primeira atualização para esta versão reconstrói os contêineres e pode levar alguns minutos. Não há migration nem mudança nos arquivos de backup. O Paramiko 4 permanece por compatibilidade com o SSH legado de MikroTik e seu aviso de baixa severidade continua aberto. Veja [a revisão de segurança](SECURITY_REVIEW_2026-12-18.md) para achados, testes e riscos restantes. Antes de atualizar, preserve APP_KEY, banco e artefatos; faça o preflight da tag, confira a saúde após a troca e mantenha o rollback disponível.

## Código v2.6.121 — 18/12/2026

Reorganização visual da Saúde do sistema: os dois painéis superiores dividem a mesma linha e a saúde dos serviços ocupa a linha seguinte. Em telas menores, os três painéis ficam empilhados. Sem migration ou alteração de dados. Validar compilação Blade e comportamento responsivo na homologação; a v2.6.120 restaura o layout anterior.

## Código v2.6.120 — 18/12/2026

Mudança de apresentação: logos locais para oito fabricantes adicionais e avatares Gato/Pica-pau nos dois presets anteriores. As chaves dos avatares, os dados e os backups não mudam. As origens dos arquivos de marca estão em `docs/VENDOR_LOGOS.md`. Validar compilação Blade, todos os 13 fabricantes e os dois presets de avatar em homologação. O rollback para v2.6.119 restaura os arquivos e rótulos anteriores.

## Código v2.6.119 — 18/12/2026

No menu `upgrade.sh`, a seleção da tag já instalada encerra após a pré-verificação do commit. Não cria backup, não pede confirmação e não reconstrói contêineres. O `update.sh` informa explicitamente que não é necessário atualizar. Sem migration. Teste de menu interativo e demais testes de atualização em `scripts/test_update_channel.py`.

## Código v2.6.118 — 18/12/2026

O `update.sh` compara `compose.yml`, `docker/` e `engine/requirements.txt` entre os commits. Se não houver mudança nesses arquivos, verifica se todas as imagens dos serviços com `build` existem localmente e reutiliza as imagens. Se houver mudança, faltar uma imagem ou falhar a inspeção, mantém `docker compose build`. O rollback automático continua reconstruindo por segurança. O primeiro upgrade para v2.6.118 é executado pelo script da versão instalada e ainda usa a construção antiga. Sem migration ou alteração de dados. Validar `scripts/test_update_channel.py`, `bash -n update.sh`, atualização real em homologação e um próximo upgrade de código para observar a mensagem de reutilização.

## Código v2.6.117 — 18/12/2026

Reversão visual da v2.6.116. Os arquivos `app/public/assets/app.css` e `app/resources/views/components/vendor-badge.blade.php` são idênticos aos da v2.6.115. A tag mantém a sequência de atualização para uso do `update.sh`. Sem migration ou alteração dos backups.

## Código v2.6.116 — 18/12/2026

O componente de fabricante passa a mostrar nome seguido do ícone. Na tabela de artefatos, a coluna de fabricante usa 122 px, marcador de 20 px e largura mínima de 872 px. O nome usa uma linha e reticências para nomes personalizados maiores. Sem migration ou alteração dos backups.

## Código v2.6.115 — 18/12/2026

Ajuste apenas de CSS na tabela de artefatos: fabricante de 160 para 138 px, marcador de 30 para 26 px e largura mínima de 910 para 888 px. Mantém espaço para A10 Networks e FiberHome, reduzindo o vazio antes de Tipo. Sem migration ou alteração dos backups.

## Código v2.6.114 — 18/12/2026

Altera apenas a apresentação da restauração do sistema e da coluna Conta na Auditoria. O fluxo de upload, validação e restauração permanece o mesmo. Sem migration ou alteração dos backups. Testes: WebSystemRestoreTest e AuditTest em ambiente isolado; compilação Blade. Reverter para v2.6.113 restaura o layout anterior.

## Código v2.6.113 — 18/12/2026

Amplia a coluna Fabricante para 160 px e a largura mínima da tabela para 910 px, preservando os nomes A10 Networks e FiberHome em uma linha. A v2.6.112 foi interrompida antes da instalação ao identificar o segundo nome afetado. Sem migration ou alteração dos backups.

## Código v2.6.112 — 18/12/2026

Ajuste visual da coluna Fabricante em Artefatos: largura de 126 px, tabela mínima de 875 px no modo tabular e nome em uma linha com reticências apenas para nomes maiores. Corrige a quebra de “FiberHome” observada em notebook. Sem migration ou alteração dos backups. Reverter para v2.6.111 restaura o layout anterior.

## Código v2.6.111 — 18/12/2026

Somente apresentação dos fabricantes na lista e nos detalhes de artefatos. Dois ícones locais foram adicionados; fabricantes sem arquivo aprovado usam sigla e mantêm o nome legível. Não há migration ou mudança nos backups. Para voltar ao visual anterior, retorne à tag v2.6.110. Validar compilação Blade, renderização da lista e visual em homologação antes de atualizar o canal recomendado.

## Código v2.6.110 — 18/12/2026

O aviso de início/fim da v2.6.108 acrescentou marcadores temporários em `mega_backup_settings`. Como a assinatura de conteúdo não os ignorava, cada cópia do sistema alterava a própria assinatura e outra cópia era criada no minuto seguinte. Os marcadores passam a ser ignorados. A conclusão do lote informa sucesso ou falhas; o alerta separado de falha individual é retirado. O token do bot salvo aparece mascarado em Notificações sem expor o segredo no HTML. Na homologação, a cópia do sistema foi pausada temporariamente enquanto a correção era preparada; reativá-la após a atualização e confirmar que a fila termina sem gerar nova cópia. Não há migration nova; backups locais e cópias dos equipamentos não são alterados. Pint e PHPUnit completo passaram (691 testes, 5.047 asserções).

## Código v2.6.109 — 18/12/2026

Corrige o rótulo do novo indicador de memória no diagnóstico e na página de saúde. Não há migration ou mudança nos backups. O canal `--latest` permaneceu na v2.6.107 durante a validação da v2.6.108. Verificar Pint, testes de saúde e a renderização da página antes de atualizar o canal.

## Código v2.6.108 — 18/12/2026

O pico normal de sete backups agendados às 01:00 disparou o alerta Telegram antigo, baseado no limite de seis itens; todos terminaram com sucesso em menos de um minuto. Esta versão remove essa notificação por quantidade e mede a saúde da fila pelo tempo de espera (10/30 minutos). Estados antigos do aviso são encerrados sem mensagem de normalização. Alertas independentes de motor, agendador e execuções travadas permanecem.

Adiciona checagem da RAM da VM via `MemAvailable`/`MemTotal` (atenção em 90%, crítico em 95%) e ajusta o aviso de uso do disco dos backups para 85% (crítico em 90%). A mensagem de retenção concluída informa a remoção conforme os limites configurados e diferencia sucesso de execução com erros.

Configurações → Notificações passa a oferecer seis categorias de avisos Telegram, todas ligadas por padrão. Alertas de equipamento informam a data do último backup válido, inclusive na normalização. O resumo omite linhas de problemas com valor zero. O MEGA avisa início e fim de cada lote e só alerta falha individual definitiva. A migration `2026_12_18_125934_add_telegram_preferences_and_mega_batch` adiciona preferências e marcadores do lote, sem alterar cópias ou políticas existentes.

Homologação isolada: Pint e PHPUnit completo (688 testes, 5.033 asserções), seguido de 67 testes direcionados (287 asserções) após o ajuste do percentual real de uso nos avisos. Antes de atualizar, executar a pré-verificação e gerar o dump habitual; depois, conferir saúde, agendador, backups e notificações. Atualizar o canal recomendado somente após validar a instância de homologação.

## Código v2.6.107 — 17/12/2026

Restauração web de `.bmdb` do MEGA com validação antes da troca, confirmação por senha, banco temporário para migrações compatíveis, dump local de rollback e `APP_KEY` recuperada em arquivo privado. O limite de upload é 8 MB; os arquivos físicos dos equipamentos não fazem parte da cópia do banco. O indicador MEGA zera após a fila terminar. Não há migration nova nesta release.

Homologação isolada: PHPUnit completo (680 testes, 4.973 asserções), Pint, Blade compilado e restauração real de PostgreSQL 17 sintético, incluindo uma cópia criada na v2.6.105 e recuperada na v2.6.106. Dados anteriores, migração necessária, chave recuperada e dump de rollback foram conferidos. Antes da atualização, confirmar cópia externa da `APP_KEY` e dos artefatos, gerar dump e executar `update.sh --tag v2.6.107 --preflight`. Depois, conferir serviços, agendador, interface, logs e backups locais. Atualizar o canal `latest.json` somente após validar a instância de homologação.

## Código v2.6.106 — 17/12/2026

MEGA: cópia inicial dos dados do painel e novas cópias somente após mudanças em cadastros e configurações, agrupadas por cinco minutos. Execuções e artefatos de equipamento não disparam a cópia do sistema. O horário diário antigo permanece no banco por compatibilidade, mas deixa de ser usado. A migration `2026_12_17_000004_track_mega_system_changes` adiciona assinaturas para detecção e não remove dados. Instalações MEGA ativas criam uma cópia de referência após a atualização; depois não repetem a cópia se o conteúdo monitorado não mudar. O botão manual ignora essa comparação. Novas cópias de equipamentos passam por gzip antes da criptografia e recebem `.gz.bmenc`; cópias anteriores `.bmenc` continuam compatíveis. A lista de resultados individuais sai da aba MEGA; os registros e a verificação de integridade permanecem no backend. Um controle resumido reenvia cópias com falha da conta ativa.

Homologação isolada: PHPUnit completo (675 testes, 4.948 asserções), Pint e Blade compilado. Na instância de teste, uma cópia de referência foi enviada e verificada no MEGA, e a execução seguinte não gerou outra cópia do sistema enquanto o envio de equipamento prosseguiu. Um arquivo sintético de 1.560.000 bytes foi compactado, criptografado, enviado ao MEGA, baixado, descriptografado e descompactado; o SHA-256 original foi preservado. O arquivo remoto sintético foi removido após o teste. `system:recovery-check` retornou HEALTHY. Para compilação manual de views, usar o usuário do PHP-FPM (`docker compose exec -u 65534:65534 -T app php artisan view:cache`) para não deixar o cache inacessível à interface. Antes de atualizar uma instalação, preservar a `APP_KEY` e os arquivos dos equipamentos fora do servidor, criar e conferir um dump, executar `update.sh --tag v2.6.106 --preflight` em checkout limpo. Validar a tag em homologação antes de alterar `latest.json`.

## Código v2.6.105 — 17/12/2026

Integração MEGA opcional para cópias criptografadas de equipamentos e dados do sistema. As migrations criam as tabelas da integração e adicionam `retention_enabled` com padrão `false`; nenhuma configuração existente é apagada. O serviço MEGA usa imagem com versão e checksum fixados. Novas cópias de equipamentos são organizadas por pasta configurada, equipamento e data; caminhos já gravados no banco continuam disponíveis. A exclusão remota automática só ocorre após ativação explícita no painel e não toca nos backups locais.

Homologação: suíte PHPUnit completa, Pint, envio real de uma cópia de equipamento pelo MEGA com verificação de SHA-256, sessão persistente após reinício, estado de recuperação saudável e interface Blade compilada. Antes da atualização de uma instalação, preservar a `APP_KEY` e os arquivos de backup fora do servidor, criar e conferir um dump atual, executar `update.sh --tag v2.6.105 --preflight` em checkout limpo. Após a atualização, conferir a saúde dos serviços, as rotinas de backup locais, a conexão MEGA caso ativada e os logs. Atualizar `latest.json` somente após validar a release publicada.

## Código v2.6.104 — 17/12/2026

Suspende a integração OneDrive atrás de `BACKUP_ONEDRIVE_ENABLED=false`, oculta o bloco em Configurações, bloqueia as rotas exclusivas e impede envio e renovação OAuth. Instalações com OneDrive ativo deixam de enviar novas cópias após a atualização; as configurações, tokens e arquivos remotos permanecem. A recuperação local de cópias anteriores e os backups dos equipamentos não mudam. Não há migration. A branch experimental do rclone permanece separada.

Homologação isolada: PHPUnit completo (657 testes, 4.860 asserções), Pint, backup criptografado de PostgreSQL 17 sintético restaurado em outro banco com contagem e hash iguais, execução das tarefas agendadas de cada minuto e da retenção diária, inspeção visual de Configurações e ensaio de atualização/rollback da v2.6.103 com configuração sintética preservada. Antes de atualizar uma instância, criar e conferir o backup do banco, confirmar a custódia separada da `APP_KEY` e dos artefatos dos equipamentos, executar `update.sh --tag v2.6.104 --preflight` e interromper em qualquer falha. Após atualizar, conferir recuperação, motor, agendador, interface e logs antes de alterar `latest.json`.

## Código v2.6.103 — 17/12/2026

Adiciona a cópia criptografada do PostgreSQL para o OneDrive em Configurações, com OAuth, renovação de token, agendamento diário, envio em partes, verificação do tamanho retornado pelo Graph, estado no painel e aviso pelo Telegram quando ativo. O modo pessoal usa `Files.ReadWrite.AppFolder`; o modo Microsoft 365 usa `Files.ReadWrite` e ainda depende de homologação real. A migration `2026_12_17_000001_create_system_backup_settings` é aditiva e inicia com o recurso desligado. O Dockerfile instala `postgresql-client-17` para gerar o dump. A restauração exige o arquivo `.bmdb`, a mesma `APP_KEY` e o comando `system:backup-decrypt`; artefatos dos equipamentos ficam fora dessa cópia. Verificação isolada: 11 testes de integração, painel, criptografia e recuperação (54 asserções). Em PostgreSQL 17 descartável, um dump com dados fictícios foi criptografado, descriptografado e lido por `pg_restore --list`. Ainda falta testar autorização Hotmail, envio e restauração completos com uma conta real antes de habilitar em produção.

## Código v2.6.102 — 16/12/2026

A wiki da MA5800-X7 foi atualizada com a saída confirmada do autosave de dados e configuração às 00:30 e do envio FTP habilitado às 01:00. O recebimento do primeiro ciclo agendado e a integridade no painel permanecem pendentes. Sem mudança de código ou dados. Verificação: `git diff --check`.

## Código v2.6.101 — 16/12/2026

Somente a wiki Huawei OLT foi atualizada com os logs de autenticação e recebimento FTP da MA5800-X7, separando teste manual, acionamento manual do auto-backup e disparo periódico ainda pendente. Sem alteração de código ou dados. Verificação: `git diff --check`.

## Código v2.6.100 — 16/12/2026

O `setup.sh` passa os quatro CIDRs privados e CGNAT para a primeira instalação. `install.sh` grava a lista também no banco por `ftp:acl-bootstrap` antes de iniciar o aplicador do host; o comando não substitui uma lista já configurada, inclusive em `--resume`. O guia de instalação e a wiki Huawei OLT foram atualizados. O ciclo FTP automático de 01:00 permanece pendente de observação; o teste manual não o comprova. Verificações: teste `FtpAccessSettingsTest` com SQLite em memória, Pint nos arquivos PHP alterados, `bash -n` e `git diff --check`. Sem migration.

## Código v2.6.99 — 16/12/2026

O driver Huawei VRP SSH responde `N` somente ao aviso observado no NE8000 F1A após autenticação, antes de executar qualquer comando. O teste da credencial e o backup usam a mesma leitura inicial; sem o aviso, nenhum comando extra é enviado. A política AAA e a senha do roteador permanecem iguais. Passaram 157 testes Python do motor, incluindo regressão com aviso fragmentado e fluxo sem aviso.

## Código v2.6.98 — 16/12/2026

Documentação do primeiro acesso após a instalação: usuário inicial, senha única exibida no terminal e renovação pelo comando `app:create-admin --bootstrap` somente enquanto o cadastro inicial não foi concluído. O README aponta para o procedimento. Nenhum código de aplicação, migration ou configuração operacional foi alterado. Verificação: `git diff --check` e conferência do comando com `CreateAdminUser`.

## Código v2.6.97 — 16/12/2026

A branch padrão passa a conter a árvore validada da v2.6.96 e a descender tanto da antiga `main` quanto da release. O `setup.sh` da instalação nova, quando executado na `main`, seleciona a tag estável mais recente e confere `VERSION`; falha de consulta interrompe a instalação. O checkout explícito de tag e o `--resume` não trocam release. O código da aplicação não mudou em relação à v2.6.96. Publique as próximas releases a partir desta linha de histórico para manter o `upgrade.sh` compatível com clientes instalados pela `main`. Verificação: `bash -n setup.sh` e ancestralidade de v2.6.77 para v2.6.97.

## Código v2.6.96 — 16/12/2026

Na auditoria ponta a ponta, a suíte completa encontrou um erro 500 ao recriar conta FTP com vínculo legado desativado da política selecionada: a tentativa de criar outro vínculo violava a unicidade por equipamento e política. `HuaweiFtpBackupPolicy::ensure()` agora reutiliza esse vínculo, remove a credencial FTP legada e o reativa; backups e recibos anteriores permanecem. O teste de login por proxy deixou de depender da `APP_URL` externa ao teste. Passaram 647 testes Laravel (4.808 asserções), 156 testes Python do motor e Pint. `system:recovery-check` e `engine:health` da homologação estavam saudáveis. A release descende da v2.6.95 e não inclui skills da main.

## Código v2.6.95 — 16/12/2026

O instalador já executa `migrate` e `db:seed` em banco novo; o seeder foi alinhado às sete políticas ativas da homologação. MikroTik SSH passa a diário 02:00, ZTE OLT SSH a diário 01:30, e FiberHome OLT a diário 01:00 com `fiberhome_transfer=ftp`. Huawei SSH, FTP Geral, OLT-VSOL e A10 Backup do Sistema já coincidiam. Todas ficam ativas, com retenção de 30 dias. Não são criados equipamentos, vínculos, credenciais ou contas FTP. O seeder continua a preservar qualquer instalação com políticas existentes, portanto a atualização não troca configurações de clientes. Passaram 68 testes Laravel (493 asserções) de políticas e agendamento; Pint passou. A release descende da v2.6.94 e não inclui skills da main.

## Código v2.6.94 — 16/12/2026

A mensagem MA5600 esclarece que `sysname` não aparece no arquivo FTP, sem inferir ausência de nome no equipamento. Coleta SSH de leitura #2348 da MA5680T concluiu com artefato íntegro e confirmou a presença de `sysname` na configuração atual; o FTP #2347 segue íntegro e sem esse campo. A mensagem não expõe o nome. É apenas texto, sem migration ou alteração da análise. Passaram 44 testes Laravel (564 asserções) de FTP Huawei. A release descende da v2.6.93 e não inclui skills da main.

## Código v2.6.93 — 16/12/2026

Uma configuração MA5600 com cabeçalho, horário e estrutura global reconhecidos recebe status de análise Reconhecido mesmo sem `sysname`; a ausência do nome continua informada no detalhe. O critério MA5800 permanece igual. Passaram 79 testes Laravel (676 asserções) de FTP Huawei e auditoria; Pint passou. Depois da atualização, repetir a análise dos cinco artefatos MA5680T disponíveis para atualizar o resultado exibido. A release descende da v2.6.92 e não inclui skills da main.

## Código v2.6.92 — 16/12/2026

A seção Retenção em Configurações mostra o botão de ativação mesmo sem prévia, desabilitado com orientação até haver prévia recente; o botão de desativação aparece quando a limpeza está ligada. A proteção de prévia e confirmação no servidor permanece. A análise identifica uploads temporários Pure-FTPd históricos como incompletos, e a página de execução não exibe download desses artefatos; o endpoint já recusava esse download. Passaram 92 testes Laravel (821 asserções) em FTP, retenção e artefatos; Pint passou. Após a atualização, repetir a análise dos quatro arquivos temporários disponíveis para atualizar seus avisos. A release descende da v2.6.91 e não inclui skills da main.

## Código v2.6.91 — 16/12/2026

Corrige o reconhecimento do cabeçalho MA5600 observado no artefato da execução 2347; a regra exige também os marcadores de horário e configuração global. A interface da retenção melhora textos e organiza botões sem alterar a lógica ou exigir migration. Passaram 99 testes Laravel (799 asserções) nas áreas de análise, auditoria e retenção; Pint passou. Depois da atualização, repetir a análise dos artefatos FTP disponíveis que ainda têm resultado desconhecido, sempre após verificar SHA-256. A release descende da v2.6.90 e não inclui skills da main.

## Código v2.6.90 — 16/12/2026

A análise FTP reconhece a estrutura MA5600, identifica o invólucro DBv2 de arquivos `.dat` Huawei e ZIPs com diretório válido, sem afirmar que o conteúdo interno pode ser restaurado. A tela de execução apresenta o motivo do resultado. A nova análise de históricos usa `EngineJobService::reanalyzeStoredFtp()`, que exige execução concluída, artefato disponível e SHA-256 íntegro antes de registrar um novo evento; arquivos de backup permanecem intactos. Passaram 87 testes Laravel (757 asserções) das áreas FTP e auditoria; Pint passou. A release descende da v2.6.89 e não inclui skills da main.

## Código v2.6.89 — 16/12/2026

A tela de execução prioriza resultado, horários e arquivo com download; dados técnicos ficam em painel expansível. A auditoria explica a ausência de IP em ações internas e de autenticação sem endereço. A migration renomeia apenas as políticas padrão FiberHome OLT Telnet e A10 Backup Completo; não altera vínculos, método ou programação. Passaram 142 testes Laravel (1.135 asserções) e Pint. A release descende da v2.6.88 e não inclui skills da main.

## Código v2.6.88 — 16/12/2026

O dashboard oculta o bloco Backups em atraso quando a contagem é zero e o exibe normalmente quando há algum atraso. Passaram 5 testes de dashboard (34 asserções) e Pint. Não há migration. A release descende da v2.6.87 e não inclui skills da main.

## Código v2.6.87 — 16/12/2026

Remove apenas as frases de ajuda dos campos Nome do equipamento e Fabricante no formulário de equipamentos. A opção de cadastrar outro fabricante permanece no seletor. É uma alteração de texto, sem mudança de comportamento ou migration. A release descende da v2.6.86 e não inclui skills da main.

## Código v2.6.86 — 16/12/2026

A migration adiciona `backup_policies.schedule_changed_at` sem alterar políticas antigas. Ao criar ou editar o agendamento, a aplicação registra a nova data; a saúde compara o último sucesso com essa mudança e evita alertas prematuros após trocar a frequência. Edições apenas de nome não reiniciam o prazo. A ajuda de intervalo FTP no formulário de equipamentos fica genérica. Passaram 94 testes Laravel (585 asserções) de saúde, políticas, notificações e dashboard; Pint passou. No ambiente de homologação, o backup anterior às 10h57 locais mostra a política FiberHome semanal, e a alteração para diária ocorreu às 11h27 locais; preencher `schedule_changed_at` dessa política com esse horário após a atualização, preservando o horário diário das 01h. A release descende da v2.6.85 e não inclui skills da main.

## Código v2.6.85 — 16/12/2026

A política ZTE SSH passa a se chamar ZTE OLT SSH e fica limitada a OLTs ZTE; a migration preserva o agendamento e o histórico. O dashboard apresenta uma lista de até cinco backups atrasados com acesso ao histórico, baseada no serviço de saúde dos equipamentos. Na página de saúde, o painel de alertas se alinha ao lado de Backups armazenados em telas largas e empilha em telas menores. Passaram 56 testes Laravel (453 asserções) e Pint. A homologação registrava uma atenção para olt-fiberhome por backup atrasado antes desta release. A release descende da v2.6.84 e não inclui skills da main.

## Código v2.6.84 — 16/12/2026

A ajuda exibida ao selecionar agendamento diário na política usa uma frase curta e sem repetição. É apenas uma alteração de texto; não há mudança no agendador nem migration. A release descende da v2.6.83 e não inclui skills da main.

## Código v2.6.83 — 16/12/2026

O menu Ações de equipamentos elegíveis mostra o atalho FTP somente se não existir conta FTP atribuída ao equipamento. A janela associada segue a mesma condição. A área de contas FTP continua disponível para consultar ou reativar contas existentes. Passaram 31 testes Laravel de equipamentos (442 asserções) e Pint. Não há migration. A release descende da v2.6.82 e não inclui skills da main.

## Código v2.6.82 — 16/12/2026

A política Huawei SSH aceita OLT e rede com o mesmo fabricante. O engine resolve o driver a partir do fabricante e do tipo gravados no equipamento. A migration consolida vínculos Huawei de rede na política baseada na antiga OLT, preservando as execuções e arquivando políticas e associações antigas. O horário compartilhado da homologação é 01h. Vínculos com execução em andamento ou conflito não são alterados. A edição SSH oculta tipo, método e artefato; a lista mostra somente o nome, sem subtítulo nem coluna Método. Passaram 60 testes Laravel (476 asserções), 39 testes Python e Pint. A release descende da v2.6.81 e não inclui skills da main.

## Código v2.6.81 — 16/12/2026

As janelas de criação e edição de política deixam de fechar por clique fora, como já ocorre em equipamentos e credenciais. A mudança é somente na interação das janelas; não há migration. A release descende da v2.6.80, inclui a simplificação da FTP Geral e não inclui skills da main.

## Código v2.6.80 — 16/12/2026

A edição da FTP Geral exibe nome, retenção, observações, estado ativo e a orientação de envio pelo equipamento. Campos fixos de escopo, método, artefato e início não aparecem na edição. O servidor mantém FTP como configuração manual recebida, sem escopo de fabricante ou tipo, e rejeita a criação de política FTP restrita. Uma política FTP antiga ainda ativa preserva seu escopo ao editar nome ou retenção. Passaram 113 testes Laravel (1.281 asserções) de políticas, Huawei FTP e equipamentos. Não há migration. A release descende diretamente da v2.6.79 e não inclui skills da main.

## Código v2.6.79 — 16/12/2026

A política FTP Geral aceita fabricantes cadastrados e novos, sem escopo de fabricante ou tipo. Cada equipamento mantém sua conta FTP exclusiva; o dispositivo define como gerar e enviar o arquivo. O formulário da política mostra somente instruções gerais de recepção e retenção. FiberHome OLT mantém Telnet + FTP e VSOL V1600GT continua sem FTP; verificações de arquivos MikroTik e ZTE permanecem. Há duas migrations: a primeira cria a política geral ativa em instalações existentes, mesmo quando há uma política geral de teste inativa; a segunda migra vínculos FTP ativos com a mesma retenção. Associações e políticas antigas são arquivadas sem alterar histórico nem observações; a retenção dos arquivos antigos continua ligada à política original. Execuções em andamento e políticas com retenção diferente ficam para revisão. Passaram 151 testes Laravel (1.581 asserções) com SQLite em memória; Pint passou. A tag parte diretamente da v2.6.78 e não inclui as skills da main.

## Código v2.6.78 — 16/12/2026

O cadastro e a edição de equipamentos e credenciais, a criação de conta FTP e a troca de senha FTP deixam de fechar ao clicar fora da janela e não são enviados por Enter nos campos de texto. Os botões continuam executando as ações. As mensagens padrão de validação e autenticação aparecem em português, incluindo o IP de gerenciamento inválido. A cópia Huawei para Telegram envia uma configuração validada mesmo sem o arquivo de dados; pares completos continuam agrupados. Passaram 22 testes de cópia Telegram (130 asserções) e 71 testes de equipamentos, credenciais e FTP (792 asserções), com SQLite em memória. Um teste FTP antigo foi ajustado para verificar que o caminho interno da conta não aparece na prévia de exclusão. Pint passou. Não há migration. Esta tag contém apenas as alterações do painel e Telegram posteriores à v2.6.77; as skills independentes de diagnóstico que estão na main foram excluídas da versão do cliente. A atualização do cliente continua dependente do fluxo `upgrade.sh` com backup e pré-verificação.

## Código v2.6.77 — 14/12/2026

Notificações individuais de equipamento no Telegram têm tolerância de 24 horas desde `devices.created_at` enquanto não há primeiro backup válido. Falhas de teste antes do primeiro sucesso e ausência do primeiro FTP ficam em espera; após o primeiro sucesso do método, novas falhas voltam a alertar. Estados ativos que passaram a ser adiados são desativados sem emitir uma falsa normalização. Saúde do painel, alertas de sistema/FTP e resumo de falhas do período não mudam. A OLT-BASE do laboratório foi cadastrada às 17:35 UTC e recebeu avisos durante a homologação antes do primeiro backup FTP; a nova regra cobre esse caso. Passaram 36 testes de notificações e saúde de equipamento (126 asserções). Não há migration. Reiniciar `scheduler` para aplicar a regra e `app` para leitura consistente do código.

## Código v2.6.76 — 14/12/2026

A página de auditoria agora esclarece que cada linha registra uma etapa imutável. Solicitações de inspeção e exclusão FTP com resultado técnico `pending` são exibidas como **Solicitado**; a conclusão continua em evento separado, sem reescrever o passado. Verificação somente leitura no ambiente de teste: 46 eventos FTP `pending`, todos com evento posterior da mesma conta; zero contas em exclusão e zero erros de sincronização. Passaram 34 testes de auditoria (102 asserções) e Pint. Não há migration. Reiniciar o serviço `app` para atualizar a apresentação no PHP-FPM.

## Código v2.6.75 — 14/12/2026

A prévia de exclusão FTP usava um relatório físico válido por 45 segundos. No ambiente de teste, a conta `firmware` (#3) recebeu a inspeção às 22:04:42 UTC, mas a prévia já voltou a bloquear às 22:05:36 UTC. O operador repetiu a tentativa e a auditoria registrou `ftp.account.delete_all` com resultado `success` às 22:05:42 UTC. O relatório agora vale cinco minutos para permitir a confirmação humana; a revogação ainda executa `deletion.cleanup`, que planeja e verifica novamente o estado físico, bloqueando upload recente e claim ativo. Passaram 25 testes de exclusão FTP (240 asserções) e Pint. Não há migration. Reiniciar o serviço `app` para garantir a leitura da alteração pelo PHP-FPM.

## Código v2.6.74 — 14/12/2026

O reconciliador FTP agora prioriza uma exclusão pendente com base no arquivo de senhas publicado: retira as contas inativas, reconstrói o PureDB e conclui a limpeza sem chamar `ftp:secret` para outras contas. Se a geração do PureDB falhar, preserva os arquivos publicados e mantém a exclusão pendente para nova tentativa. A sincronização normal continua no ciclo seguinte. Foram aprovados 23 testes Python do administrador FTP; a geração de PureDB vazio também foi verificada com o binário real em arquivos temporários. Não há migration. A versão exibida no painel acompanha o arquivo `VERSION` montado no contêiner web.

## Código v2.6.73 — 14/12/2026

O painel mostra no rodapé do menu lateral a versão do checkout ativo, obtida do arquivo `VERSION` montado em `/var/www/VERSION` em modo somente leitura no contêiner web. A montagem fica fora de `/var/www/html`, que já é um volume de código somente leitura. O atualizador precisa recriar o serviço `app` ao aplicar a nova configuração do Compose. Não há migration. A falha `ftp:secret` observada durante a exclusão anterior foi transitória: a revogação concluiu na tentativa seguinte, e não há contas com erro nem exclusões pendentes. O reconciliador continua fazendo novas tentativas automaticamente; a ocorrência não pode ser descartada em futuras falhas de serviço.

## Código v2.6.72 — 14/12/2026

Remove a seção expansível de detalhes técnicos da prévia de exclusão FTP e exibe o aviso de exclusão solicitada no fluxo da lista, sem posicionamento flutuante. O processo assíncrono, as confirmações e as proteções não mudam. Na instalação de teste, a conta de servidor de arquivos usada na homologação foi excluída pelo operador: a auditoria registrou solicitação e conclusão, e não restaram exclusões pendentes nem contas com erro de sincronização. Passaram 24 testes de exclusão FTP (238 asserções). Não há migration.

## Código v2.6.71 — 14/12/2026

A prévia da exclusão FTP em `/ftp/accounts/{id}?deletion_preview=1` usa uma página própria baseada na organização da exclusão de equipamentos. O link **Excluir conta** leva à prévia; a confirmação só habilita a frase e o campo após selecionar um modo. Os detalhes físicos continuam disponíveis, recolhidos. Permissões, validações, inspeção física, frases exigidas e efeitos dos três modos não foram alterados. Passaram 629 testes Laravel (4.626 asserções). Não há migration nem exclusão de dados na atualização.

## Código v2.6.70 — 14/12/2026

Atualiza somente a janela de exclusão de contas FTP. A prévia prioriza o resumo do impacto e os três modos, com os detalhes técnicos recolhidos. A confirmação, o bloqueio de segurança, a inspeção física e os efeitos de cada modo permanecem os mesmos. Os 24 testes de exclusão FTP passaram (236 asserções). Não há migration nem exclusão de dados nesta atualização.

## Código v2.6.69 — 14/12/2026

Nos recebimentos FiberHome Telnet + FTP armazenados, a conta FTP e o dashboard exibem o nome final do artefato, como `OLT-FIBERHOME_20261214175657.cfg`, em vez do identificador usado no envio. O nome original continua no registro para correlação e auditoria. Os demais fabricantes e os arquivos rejeitados conservam seus nomes. Passaram 5 testes FiberHome (51 asserções) e 23 testes de conta FTP/dashboard (207 asserções). Não há migration.

## Código v2.6.68 — 14/12/2026

Corrige o histórico da conta FTP no modo FiberHome Telnet + FTP. A conclusão da execução grava o artefato e o recebimento da conta na mesma transação; também associa a execução à conta FTP. Na instalação de teste, o recebimento da execução #2292 foi vinculado à conta `olt-fiberhome` após verificar o artefato #1052. O detalhe da conta agora mostra o último recebimento e o arquivo `bm-exec-2292.cfg`; o aviso de credencial alterada desapareceu. O texto para futuras rotações informa que o Backup Manager usa a nova senha automaticamente. Passaram 629 testes Laravel (4.616 asserções). Não há migration; o histórico já concluído em outras instalações não é preenchido automaticamente.

## Código v2.6.67 — 14/12/2026

A política FiberHome OLT Telnet oferece duas opções de coleta na mesma política: terminal ou Telnet + FTP. A migration aditiva `2026_12_14_220000_add_fiberhome_transfer_to_backup_policies` mantém `terminal` como padrão em instalações existentes. Para usar FTP, configure uma conta FTP de finalidade Backup vinculada à OLT, aguarde o provisionamento, confirme destino IPv4 e ACL/NAT e selecione **Disparar envio FTP pela OLT**. Não é preciso configurar agendamento de FTP na OLT; o motor dispara o comando `upload ftp config` pela sessão Telnet. Na OLT FiberHome V104R002 do ambiente de teste, a execução manual #2292 concluiu com artefato #1052 de 90.338 bytes; `ArtifactStorage::verify()` retornou `valid`. A política local ficou no modo FTP. Passaram 629 testes Laravel (4.607 asserções) e 156 testes Python. O agendamento automático ainda não foi testado em campo. Antes da migration local, foi gerado o dump `system-backup-20261214175157.dump` e o manifesto correspondente.

## Código v2.6.66 — 14/12/2026

Inclui o driver de coleta Telnet da OLT FiberHome V104R002, o teste de credencial, a política padrão e a wiki de homologação. A migration `2026_12_14_210000_add_fiberhome_telnet_policy` adiciona a política a bancos existentes somente quando não há outra política FiberHome OLT Telnet; em instalação nova, o seeder fornece a política. Também exige pedido explícito para reprocessar arquivos FTP em quarentena por `missing_backup_policy`, restaura o botão na conta FTP e evita anunciar no Telegram arquivos recebidos antes da ativação da cópia como se fossem novos. Os quatro arquivos históricos recuperados no ambiente de teste permanecem no histórico. Passaram 627 testes Laravel (4.590 asserções) e 152 testes do motor Python. Neste ambiente, a migration está aplicada e `system:recovery-check` e `engine:health` estão saudáveis.

## Código v2.6.65 — 14/12/2026

Roteadores e switches Huawei de rede sem conta FTP ativa agora mostram **Huawei FTP** e o atalho **Criar conta FTP** no modal **Política de backup**. O formulário de criação abre com o equipamento selecionado. A política FTP continua dependendo de uma conta ativa, e o cadastro da conta prepara a associação compatível. Passaram 31 testes de Equipamentos (437 asserções), e Pint passou. Não há migration.

## Código v2.6.64 — 14/12/2026

O dashboard consulta os recebimentos FTP diretamente; por isso a ocultação da v2.6.63 na página da conta ZTE não se aplicava ao quadro **Recebimentos FTP recentes**. A consulta agora exclui apenas os dois `.txt` auxiliares ZTE rejeitados por extensão, antes de selecionar os cinco recebimentos mais recentes. Recibos de outros arquivos e contas permanecem visíveis, e os registros não são apagados. Passaram 23 testes de dashboard e contas FTP (204 asserções), e Pint passou. Não há migration.

## Código v2.6.63 — 14/12/2026

Na conta FTP de OLT ZTE, os dois arquivos auxiliares `cfg_patchCfgForOam.txt` e `cfg_patchcfgforoam.txt` deixam de aparecer na lista de envios quando rejeitados por extensão. Os recibos continuam em quarentena no banco, enquanto outras rejeições permanecem visíveis. O trio de backup `startrun.dat`, `startrun.sav` e `patch.cfg` permanece disponível. Passaram 20 testes de contas FTP (185 asserções), e Pint passou. Não há migration.

## Código v2.6.62 — 12/12/2026

O seeder cria a política padrão **A10 Backup Completo** como **Ativa** em banco novo. Nas instalações existentes, a migration ativa somente a política padrão que ainda está sem vínculo, inativa e não arquivada. Políticas personalizadas e políticas já vinculadas não são alteradas. O formulário permite manter uma política A10 ativa com a integração desligada, mas o servidor continua recusando vínculo e execução A10 até `BACKUP_A10_ENABLED=true` e a transferência estarem preparados. Passaram 36 testes de políticas (276 asserções) e 19 de execuções (141 asserções).

## Código v2.6.61 — 12/12/2026

A política padrão A10 foi renomeada para **A10 Backup Completo** no seeder e, nas instalações existentes, por migration restrita ao nome anterior **A10 TH1040** e método `a10_system`. A migration é idempotente e preserva políticas com nome personalizado, vínculos, retenção e estado ativo. O nome genérico indica o tipo de backup, não valida compatibilidade com qualquer modelo ou versão; o driver atual exige ACOS 4.1.4-GR1-P14 e foi testado no TH1040. Antes de usar um 3030S, confirme versão, comandos e transferência em teste controlado. Passaram 35 testes de políticas (272 asserções).

## Código v2.6.60 — 12/12/2026

O escopo `network` nas Políticas agora aparece como **Equipamentos de rede (inclui firewalls)**, inclusive na política A10. O inventário do lab classifica o TH1040 como Firewall, função CGNAT; o escopo da política continua por fabricante e tipo técnico, não por modelo ou função. A wiki identifica o limite de homologação do driver A10: ACOS 4.1.4-GR1-P14 no TH1040. Mudança de texto e documentação, sem alteração no banco, nos vínculos ou no motor. Não há migration.

## Código v2.6.59 — 12/12/2026

A política **A10 TH1040** agora vem no catálogo padrão (`a10_system/binary/manual`, escopo A10 Networks/rede, retenção de 30 dias) mesmo sem A10 cadastrado. Em bancos existentes sem política A10, a migration cria essa linha e a deixa inativa quando `BACKUP_A10_ENABLED=false`; não cria equipamentos, credenciais nem vínculos. Se já existir qualquer política de método A10, inclusive personalizada ou arquivada, a migration não a altera nem duplica. Em banco novo, a migration não insere nada antes do seeder, que cria o catálogo completo. A atualização do cliente ainda deve seguir o fluxo habitual; a política visível e inativa não habilita o backup A10. Passaram 34 testes de políticas (269 asserções).

## Código v2.6.58 — 12/12/2026

A [wiki do Hillstone SG-6000](WIKI_HILLSTONE.md) registra a integração FTP Push validada no StoneOS 5.5R10P2, incluindo preparo da política, conta, origem permitida, exportação manual, auto-backup e diagnóstico. O FTP registrou upload automático e o painel confirmou **Armazenado** às 17:15:27 no fuso da instância, após dois envios manuais. O guia usa identificadores fictícios e marcadores para segredos. Atualização somente de documentação, sem testes de código ou migration.

## Código v2.6.57 — 12/12/2026

A revisão das datas exibidas no painel confirmou o fuso da instância nas listas e detalhes de FTP, execuções, artefatos, relatórios, auditoria, saúde, usuários e tokens. Foram corrigidos dois usos restantes de UTC nos ZIPs: o nome do download ZTE e a data que identifica pares manuais de configuração e dados Huawei. Pares recebidos antes e depois da meia-noite UTC, mas no mesmo dia local, continuam juntos. Passaram 21 testes focados (125 asserções) e 46 testes dos fluxos de painel (176 asserções). Não há migration; atualizar o cliente pelo fluxo habitual.

## Código v2.6.56 — 12/12/2026

Na lista **Todos FTP**, a coluna “Último recebimento” formatava diretamente o timestamp UTC do banco; por isso o recebimento Hillstone das 16:04 aparecia como 19:04, dando a impressão de um envio automático novo. A coluna agora usa `InstanceTimezone`, como o detalhe da conta. As telas de token de integração passam a usar o mesmo fuso para o vencimento. O formulário de nova conta FTP inclui o fabricante na consulta dos equipamentos, corrigindo o gerador de senha alfanumérica Hillstone da v2.6.55 nessa tela. Passaram 29 testes focados (278 asserções). Não há migration; a atualização não cria nem altera recebimentos ou backups.

## Código v2.6.55 — 12/12/2026

O StoneOS do SG-6000-E5760P aceitou a exportação FTP manual, mas recusou a configuração do auto-backup com senha contendo símbolos: `The FTP password can contain only numbers and letters`. Na criação e rotação da conta FTP Hillstone, o painel agora gera 24 caracteres alfanuméricos e valida o mesmo formato no servidor. A instalação atual deve rotacionar a senha da conta Hillstone, aguardar o provisionamento e atualizar a senha no comando de auto-backup. O arquivo manual já recebido permanece armazenado. Passaram 22 testes focados (199 asserções). Não há migration.

## Código v2.6.54 — 12/12/2026

Ao atualizar uma instalação que já tenha Hillstone ativo de rede cadastrado sem vínculo FTP, a migration cria a política `Hillstone FTP` (`ftp_push/config/manual`, retenção de 30 dias, escopo Hillstone/rede) se não houver outra equivalente ativa e vincula os equipamentos elegíveis. Não altera vínculos FTP existentes nem reativa vínculos desativados. Novas instalações recebem a política pelo seeder. Depois da atualização, confirme o vínculo no painel, crie a conta FTP exclusiva e valide o recebimento de um arquivo real. Passaram 34 testes focados (285 asserções). A migration não remove políticas ou vínculos no rollback para preservar histórico.

## Código v2.6.53 — 12/12/2026

O botão **Testar conexão SSH** da credencial Hillstone de rede agora usa somente uma prova de autenticação e de chave SSH. Não abre shell nem executa backup; a validação do FTP continua exigindo um arquivo enviado pelo equipamento e um artefato íntegro no painel. Passaram 6 testes focados do motor. Não há migration.

## Código v2.6.52 — 12/12/2026

Para receber configuração do Hillstone SG-6000-E5760P, crie uma política ativa `ftp_push/config/manual` com escopo Hillstone/rede, associe-a ao equipamento e crie uma conta FTP de backup exclusiva e provisionada. Configure no StoneOS o usuário dessa conta, o destino FTP e `path /`; o intervalo é definido no equipamento e a transferência automática ocorre quando a configuração muda. Teste primeiro a exportação manual na CLI e confira o recebimento, a execução e a integridade do artefato no painel antes de depender do automático. A recepção e o armazenamento passaram no teste sintético (1 teste, 14 asserções); o envio real do equipamento ainda depende da validação em campo. Não há migration.

## Código v2.6.51 — 12/12/2026

O detalhe da Auditoria traduz o campo `code` de falhas de backup e exibe a mensagem em português do código conhecido junto do identificador original. A alteração é apenas de apresentação; um `SSH_TIMEOUT` anterior continua exigindo a conferência da execução e do equipamento para identificar a causa. Passaram 33 testes de Auditoria (95 asserções). Não há migration.

## Código v2.6.50 — 12/12/2026

Eventos `backup.content_analyzed` com resultado `unknown` mostram “Formato não reconhecido” na lista e no detalhe da Auditoria. Os campos do detalhe foram traduzidos para “Situação” e “Mensagem”. Passaram 32 testes de Auditoria (92 asserções). Não há migration nem mudança no armazenamento dos backups.

## Código v2.6.49 — 12/12/2026

Ao usar **Apagar tudo** para uma conta FTP, os registros de cópia no Telegram vinculados aos artefatos removidos são excluídos na mesma transação. A auditoria de exclusão completa de equipamento identifica nome, ID, usuário e IP de origem quando presente. O detalhe da análise de conteúdo traduz o estado e explica os códigos conhecidos em português; `unrecognized_format` é apenas uma análise informativa e requer conferir execução e artefato. Eventos antigos sem identificação do equipamento não são alterados, mas seus detalhes de análise passam a ser traduzidos. Não há migration.

## Código v2.6.48 — 12/12/2026

O rótulo do trio ZTE na lista e nos detalhes foi simplificado para “Backup ZTE”. A composição e o download ZIP continuam iguais. Passou 1 teste focado (21 asserções). Não há migration.

## Código v2.6.47 — 12/12/2026

A lista de Artefatos reúne o trio FTP de uma OLT ZTE em um item quando os três arquivos estão disponíveis na mesma conta e dentro da janela de cinco minutos. O item mostra o tamanho somado e lista os nomes internos nos detalhes; o download continua montando o ZIP. Filtros e paginação são aplicados aos itens exibidos. Passaram 3 testes focados (46 asserções), incluindo a lista de outros fabricantes. Não há migration.

## Código v2.6.46 — 12/12/2026

O botão de download das OLTs ZTE FTP entrega ZIP para o trio completo ou para um arquivo recebido isoladamente, com nome baseado no equipamento. ZIPs originais não são encapsulados novamente. Os artefatos originais permanecem armazenados e listados individualmente; a mudança é no formato de download e no rótulo do botão. Passaram 5 testes focados (55 asserções), incluindo downloads de outros fabricantes. Não há migration.

## Código v2.6.45 — 12/12/2026

O estado `worker/idle` continua disponível na saída estruturada, mas não torna o estado geral “Desconhecido”. O resumo do CLI, da página e da API considera o processador ocioso como normal; outros estados desconhecidos continuam considerados. Passaram 4 testes focados (17 asserções). Não há migration.

## Código v2.6.44 — 12/12/2026

Na página da conta FTP de uma OLT ZTE C3xx, arquivos rejeitados que chegam entre `startrun.dat`, `startrun.sav` e `patch.cfg` não dividem o trio de backup. Os rejeitados continuam em quarentena e aparecem em itens próprios. Quando a extensão é incompatível com backup ZTE, a tela mostra as extensões aceitas. Passaram 3 testes focados (19 asserções). Não há migration. A transferência FTP da OLT pode terminar com sucesso mesmo que o Backup Manager rejeite um arquivo recebido; os dois estados devem ser conferidos separadamente.

## Código v2.6.43 — 12/12/2026

A lista de recebimentos da conta FTP ZTE deixou de exigir três arquivos para chamar um envio de armazenado. Na linha C600/C610/C650/Titan, cada arquivo recebido aparece como um envio; na C3xx, os três arquivos continuam agrupados por sequência. O rótulo resume quantidade realmente recebida e estado de armazenamento, evitando “1 de 3 arquivos · Incompleto” para um backup válido de um único arquivo da C600. Passaram 35 testes focados (258 asserções). Não há migration.

## Código v2.6.42 — 12/12/2026

A wiki da ZTE C650/Titan incorpora o ajuste real de fuso na OLT-CENTRO: `show clock` exibia `11:00:38 utc` antes de `clock timezone BRT -3` e `11:06:40 BRT` após o comando; uma conferência posterior encontrou a hora da OLT próxima de 11:10 BRT quando a referência era 14:10 UTC. O texto orienta comparar o horário com uma referência confiável, usar `clock set` somente se a hora estiver errada e observar um novo envio no horário programado para validar o backup automático. O índice da wiki aponta explicitamente para Titan. Mudança apenas de documentação; não há migration.

## Código v2.6.41 — 12/12/2026

Em `/ftp/accounts/{id}`, contas de OLT ZTE exibem um item por envio de configuração, agrupando `startrun.dat`, `startrun.sav` e `patch.cfg` recebidos em sequência. Cada item mostra horário, quantidade, resultado e tamanho total; os arquivos individuais ficam disponíveis ao abrir o item. Envios incompletos permanecem identificados como tal. Contas FTP de outros equipamentos mantêm a apresentação anterior. Passaram 16 testes do fluxo FTP (149 asserções). Não há migration.

## Código v2.6.40 — 12/12/2026

O comando de pedidos FTP agora inclui automaticamente todos os recebimentos em quarentena por `missing_backup_policy` quando a conta, o equipamento e uma política FTP compatível estão ativos. O motor usa a mesma conferência de conta, equipamento, nome, horário e tamanho da v2.6.38 antes de recuperar o arquivo. A conta FTP informa que a recuperação é automática; o botão deixou de ser necessário. Pedidos já registrados continuam válidos. Passaram 22 testes PHP (154 asserções) e 17 testes Python. Não há migration.

## Código v2.6.39 — 12/12/2026

Os comandos `ftp:reprocess-requests` e `ftp:reprocess-ack` foram incluídos na lista permitida da sessão persistente do motor. Na v2.6.38, o comando direto funcionava, mas a sessão recusava o pedido e a varredura FTP registrava apenas `ftp_orphan_scan_failed`; por isso os três arquivos da OLT-BADRA permaneceram “aguardando reprocessamento”. A atualização reinicia o motor e retoma os pedidos já registrados, sem novo clique. Falhas futuras de varredura incluem a exceção no log. O texto de saúde agora indica falta de backup FTP válido, não falta de recebimento. Passaram 42 testes PHP (218 asserções). Não há migration.

## Código v2.6.38 — 12/12/2026

A conta FTP agora exibe o motivo em português nos recebimentos rejeitados. Para arquivos recebidos antes de vincular a política, o botão **Reprocessar arquivos** registra um pedido por recebimento. O motor recupera somente arquivos retidos por `missing_backup_policy` cuja conta, equipamento, nome, horário e tamanho coincidam de forma única; os demais permanecem em quarentena. A migration adiciona `ftp_received_files.reprocess_requested_at`. Passaram 38 testes PHP (304 asserções) e 17 testes do motor Python. A instalação do cliente deve aplicar a migration pelo atualizador.

## Código v2.6.37 — 12/12/2026

O diagnóstico `engine:health` apresenta nomes e estados em português. A ausência de backup em execução aparece como “Processador de backups · Ocioso — Nenhum backup está em execução. Isso é normal.” A saída JSON mantém os códigos anteriores para integrações. Passaram 31 testes focados, com 161 asserções. Não há migration.

## Código v2.6.36 — 12/12/2026

A descrição da API de integração deixou de mencionar a Provider Ops Suite. A criação de tokens mantém a validade em dias como padrão e oferece **Sem expiração** como escolha explícita. A migration torna `integration_tokens.expires_at` opcional sem alterar as datas dos tokens existentes; revogação, exclusão, escopo, HTTPS e IP autorizado continuam aplicados. A seção de atalhos Administração foi removida de Configurações porque os destinos já estão no menu. Passaram 29 testes de integração e permissões (415 asserções). A reversão da migration é bloqueada enquanto houver tokens sem expiração.

## Código v2.6.35 — 12/12/2026

Os avisos das políticas FTP e SSH agora acompanham fabricante e tipo de equipamento. O aviso ZTE FTP descreve o agendamento na OLT e o teste manual; Huawei FTP distingue roteadores e switches de OLTs. Na lista, FTP e SSH deixam de ser repetidos no nome exibido quando a coluna Método já informa o transporte, sem alterar os nomes armazenados. Os rótulos de abrangência foram esclarecidos. Passaram 74 testes focados, com 787 asserções. Não há migration.

## Código v2.6.34 — 11/12/2026

O formulário de política explica nome, fabricante, tipo, método, artefato, agenda, observações e o vínculo posterior com o equipamento. A retenção em dias e quantidade ganhou exemplos e explica que qualquer limite pode selecionar um backup para limpeza, preservando o último válido de cada vínculo. Mudança apenas de texto; não há migration.

## Código v2.6.33 — 11/12/2026

As políticas SSH agora aceitam “A cada 15 dias”, com data inicial escolhida no calendário e horário local. A rotina agenda na data inicial e a cada 15 dias corridos, inclusive ao cruzar meses. A saúde do equipamento usa uma janela coerente com essa frequência. A migration adiciona `schedule_start_date` como coluna opcional, sem alterar políticas existentes. A limpeza automática continua separada: a política define o prazo ou a quantidade e o administrador liga a retenção em Configurações após conferir a prévia. Passaram 67 testes focados, 395 asserções.

## Código v2.6.32 — 11/12/2026

A Auditoria voltou a exibir o nome da organização do ASN junto ao número nos resumos e detalhes de autenticação. Os ícones de bandeira já são versionados; país, bandeira e organização dependem das bases locais GeoLite2 Country e ASN, que não são distribuídas no repositório. O guia de Auditoria agora inclui recuperação de bases ausentes após a instalação. A suíte de Auditoria passou com 31 testes e 83 asserções. Não há migration.

## Código v2.6.31 — 11/12/2026

A página de Credenciais usa a mesma busca local das listas de Equipamentos e Sites / POPs. O campo “Buscar nesta página” filtra as linhas carregadas por nome da credencial, equipamento, IP de gerenciamento, tipo, usuário, porta e status, com aviso quando nada corresponde. A paginação permanece; a busca não consulta outras páginas. A suíte de credenciais passou com 20 testes e 166 asserções. Não há migration.

## Código v2.6.30 — 11/12/2026

Na instalação local, o teste SSH da OLT-BADRA falhou com `SSH_TIMEOUT` em 60,11 segundos porque `docker compose up -d` manteve o processo `engine` existente, que ainda tinha o driver antigo importado. Uma leitura direta com o driver atual completou em 33–35 segundos. Após `docker compose restart engine`, a execução #2200 terminou em `succeeded` em 36 segundos e o artefato de 1.022.271 bytes passou na verificação de tamanho e SHA-256. O atualizador agora reinicia `app`, `scheduler` e `engine` após a instalação e no retorno automático; a suíte do atualizador passou com seis testes, incluindo a ordem do reinício. Não há migration. A instalação do cliente ainda precisa reiniciar o motor e testar sua OLT.

## Código v2.6.29 — 11/12/2026

O menu de atualização passou a aceitar tanto o número quanto a tag da release exibida. O teste em terminal simulado verificou os dois formatos e a ordem pré-verificação → atualização; a suíte do atualizador passou com seis testes, e a sintaxe Bash passou. Não há migration.

## Código v2.6.28 — 11/12/2026

Removido da lista de credenciais o aviso “Todos os equipamentos já possuem credencial cadastrada.” quando todos já estão vinculados. A lista existente e o filtro de equipamentos disponíveis para novo cadastro permanecem. A suíte de credenciais passou com 20 testes e 166 asserções. Não há migration.

## Código v2.6.27 — 11/12/2026

Na tentativa do cliente com v2.6.26, o Composer, a descoberta de pacotes, o Compose e `system:recovery-check` passaram; não havia migrations pendentes. O diagnóstico `engine:health` retornou estado crítico por `scheduler_stale` e avisos históricos de taxa de backup e equipamentos, fazendo o shell disparar retorno automático. O diagnóstico agora é informativo após a checagem obrigatória de recuperação; alertas ficam visíveis para análise operacional sem desfazer uma atualização válida. O teste de instalação simulada força saída 1 nesse diagnóstico e exige conclusão da atualização. Os seis testes do atualizador e a checagem sintática Bash passaram. Não há migration. O alerta do agendador no cliente ainda precisa ser investigado separadamente.

## Código v2.6.26 — 11/12/2026

Uma atualização de cliente para v2.6.25 falhou porque o Composer executou `artisan package:discover` em `docker run` sem a rede do PostgreSQL. O retorno automático também falhou no mesmo ponto; o código anterior foi restaurado, mas arquivos criados com `umask 077` ficaram ilegíveis para o PHP e causaram HTTP 500. O atualizador agora usa `composer install --no-scripts`, sobe o Compose e só então executa `artisan package:discover` no contêiner `app`; aplica a mesma ordem no retorno automático. O dump do banco continua com permissão restrita, e os arquivos versionados voltam a ser legíveis pelo aplicativo. O script pode ser carregado fora do checkout, desde que seu conteúdo corresponda exatamente ao da tag de destino, para recuperar instalações anteriores. Passaram seis testes do atualizador, inclusive a ordem completa de instalação simulada e a validação do script externo, além da checagem sintática Bash. Não há migration. A instalação do cliente precisa ser recuperada e a atualização real repetida.

## Código v2.6.25 — 11/12/2026

Em uma ZTE cadastrada como C350M, a conexão SSH e `terminal length 0` funcionaram, e `show terminal` informou `Length: 0 lines`; ainda assim, `show running-config` parou até receber espaço. O driver agora avança páginas com marcador visível e, somente durante a leitura da configuração, envia espaço após uma pausa sem marcador. Continua exigindo o prompt final e os limites de tamanho e tempo antes de salvar. Os seis testes do driver ZTE passaram. A suíte completa do motor teve uma falha isolada em `test_a10_scp_server` por `EOFError` na sessão SSH local; os outros 145 testes passaram. A correção ainda precisa ser validada por backup real na OLT do cliente. Não há migration.

## Código v2.6.24 — 11/12/2026

O vínculo de política criado pela janela do equipamento retorna à mesma janela para continuar o fluxo, inclusive o teste SSH. A suíte de políticas passou com 30 testes (246 asserções), e o Pint passou. Não há migration.

## Código v2.6.23 — 11/12/2026

O catálogo ZTE + OLT sugere apenas as seis OLTs documentadas pela Multilaser PRO, com nomes ZXA10 completos. O teste do catálogo passou com 94 asserções e o teste de preservação da digitação livre e de modelos já cadastrados passou com cinco. O Pint passou. Não há migration nem alteração de dispositivos existentes.

## Código v2.6.22 — 11/12/2026

O menu `upgrade.sh` lista releases do repositório público do código para escolha via SSH, sem token. Executa a pré-verificação antes do fluxo de backup e atualização existente. Quatro testes do atualizador passaram, incluindo a escolha pelo menu em um terminal simulado. O canal `--latest` passa a consultar o manifesto sem credenciais e só funciona se `backup-manager-updates` estiver público; enquanto estiver privado, o menu por tags continua disponível. Não há migration.

## Código v2.6.21 — 11/12/2026

O canal privado `backup-manager-updates` informa a versão disponível. O atualizador compara o SHA anunciado com a tag do repositório principal antes de trocar o código e preserva o backup, a confirmação interativa e os diagnósticos existentes. O canal exige token de leitura configurado separadamente em cada servidor. A suíte de credenciais passou com 20 testes (166 asserções), e os testes isolados do canal verificaram pré-verificação válida, rejeição de SHA divergente e proteção do token. Não há migration; a atualização em instalações de clientes ainda depende dos backups e da validação operacional de cada ambiente.

## Código v2.6.20 — 08/12/2026

Os tamanhos da lista de recebimentos da conta FTP e das prévias de exclusão de conta e artefato usam MB a partir de 1 MiB, KB a partir de 1 KiB e bytes para arquivos menores. As demais listas de backups já aplicavam esse limiar; exportações CSV conservam bytes como unidade explícita de dados. `9618110` bytes aparecem como `9,2 MB`. Passaram 66 testes focados (484 asserções). Não há migration.

## Código v2.6.19 — 08/12/2026

As consultas automáticas de execução de backup e integração FTP MikroTik redirecionam ao login quando a autenticação expira. O aviso geral de sessão já é incluído pelo layout de todas as páginas internas e fica acima dos diálogos. Passaram 29 testes focados (204 asserções). O comportamento ainda precisa ser observado em navegador real com sessão expirada. Não há migration.

## Código v2.6.18 — 08/12/2026

O aviso de sessão usa o diálogo nativo para ficar visível sobre as janelas da página de equipamentos. O prazo é conferido ao voltar à aba e na próxima interação; se o navegador suspender o temporizador do logout, a próxima verificação retoma o redirecionamento. O assistente FTP leva ao login quando sua consulta de estado detecta sessão expirada. Passaram 46 testes focados (536 asserções). A expiração em navegador real ainda precisa ser observada após esta correção. Não há migration.

## Código v2.6.17 — 08/12/2026

O FTP da Huawei foi homologado novamente na OLT-huawei-base/POP-BATISTINI com configuração e dados recebidos, ambos disponíveis e reunidos em `OLT-huawei-base-2026-12-08.zip` (dois arquivos, um envio no Telegram). O primeiro `.dat` de 8 MiB havia sido interrompido pela OLT no limite anterior; o artefato #960 foi marcado como inválido e não entra no ZIP. O teto FTP passou para 1 GiB, com leitura em partes no engine e hash em fluxo no Laravel para backups Huawei grandes. Repetições no mesmo dia são pareadas pelo horário mais próximo, dentro de seis horas, na mesma conta FTP. ZTE reúne seus três arquivos no mesmo ZIP; nomes temporários `.pureftpd-upload.*` são excluídos do fluxo de backup. A janela de sessão confere expiração ao recuperar foco.

O lock do Composer atualiza 51 pacotes, incluindo Laravel 13.45.0 e Symfony 8.2.0. `composer audit --locked` retornou zero alertas, frente aos 31 alertas anteriores em seis pacotes. A suíte isolada com o lock novo passou com 591 testes PHP; o motor passou em 143 testes e o FTP em 21. `composer install --no-dev` concluiu em checkout sintético limpo, e `install.sh --preflight` passou. A instalação ativa usa as bibliotecas novas e passou em `system:recovery-check` e nos testes focados. Não houve migration. Uma instalação completa em host novo e o comportamento de expiração em navegador real ainda não foram exercitados; cada cliente deve seguir o procedimento de atualização e validar o destino FTP em sua rede.

## Código v2.6.16 — 05/12/2026

As políticas têm campos opcionais `vendor_scope` e `platform_scope`. O catálogo mostra a abrangência, o formulário permite defini-la e a associação é filtrada e validada no servidor por fabricante e tipo; mudar a abrangência de uma política com vínculos ativos incompatíveis é recusado. A migration classifica as políticas padrão existentes pelo nome; políticas personalizadas sem escopo continuam de uso geral até serem editadas. O seeder cria apenas uma política SSH Huawei de rede, **Huawei Roteadores e Switches SSH**, e outra **Huawei OLT SSH**. Na instalação atual, a política de rede #9 foi renomeada sem trocar seu ID ou histórico; as antigas políticas #2 e #3 continuam arquivadas. A política A10 #8 foi classificada como A10 Networks/rede. Um backup do banco de controle foi feito antes da migration, que concluiu. Após o operador aprovar a chave SSH da OLT-huawei-base/MA5800-X15, a execução manual #2010 gerou o artefato #916 de 1.227.629 bytes, com `ArtifactStorage::verify()` = `valid`. A tentativa anterior #2009 parou com `SSH_HOST_KEY_UNKNOWN` e não gerou artefato.

## Código v2.6.15 — 05/12/2026

Na OLT-huawei-IPE (MA5800-X17), a primeira coleta manual SSH, execução #2006, falhou com `ARTIFACT_INVALID` e não gerou artefato; o motivo específico não ficou registrado nessa tentativa. A segunda e a terceira coletas, execuções #2007 e #2008, concluíram com artefatos #914 e #915 de 222.488 bytes cada. `ArtifactStorage::verify()` retornou `valid` em ambos. Para futuras falhas, o driver registra no log apenas o ID da execução, tamanho da resposta e se a rejeição ocorreu por erro de CLI ou saída curta; não registra conteúdo da configuração. A política #13 permanece manual e vinculada somente à OLT-huawei-IPE. A sintaxe da linha MA56xx foi documentada, mas ainda não há execução real dessa linha. Não há migration.

## Código v2.6.14 — 05/12/2026

O driver `huawei/olt/ssh_pull` coleta a configuração textual de OLTs Huawei com chave SSH verificada. A sessão executa `undo interactive`, `undo smart`, `scroll`, `enable` quando o prompt inicial é `>`, e `display current-configuration`. Paginação, prompt de senha adicional, erro explícito da CLI, saída vazia/curta ou ausência do prompt final impedem a criação do artefato. A política **Huawei OLT SSH** é criada pelo seeder como manual, ativa e com retenção de 30 dias, sem vínculo automático. Na instalação atual, foi criada como política #13, sem associação; o motor foi reiniciado com a fila vazia. O FTP atual permanece disponível. A sintaxe `scroll` é conhecida na família MA56xx, mas não há execução real SSH dessa linha validada nesta instalação; o operador deve testar cada linha antes de definir agenda. Não há migration.

## Código v2.6.13 — 05/12/2026

O modal **Política de backup** do equipamento ganhou o botão **Testar backup SSH**: cria e enfileira uma execução somente para o vínculo SSH selecionado, com bloqueio de duplicatas; durante o processamento mostra **Acompanhar execução**. A leitura ZTE passou a examinar só os pacotes recentes para detectar paginação e o prompt, mantendo limite de 8 MB e tempo máximo de cinco minutos com limite de inatividade de 30 segundos. A C650 não inclui `end` no fim de `show running-config`, por isso a aceitação exige o retorno do prompt, ausência de erros de CLI e saída textual não vazia, sem exigir essa linha. Na instalação atual, a OLT-VARAN/C650 concluiu a execução SSH **#2005**, gerou o artefato **#913** de **4.620.072 bytes**, e `ArtifactStorage::verify()` retornou `valid` por tamanho e SHA-256. As execuções de diagnóstico #2001 e #2002 foram canceladas após timeout; #2003 e #2004 falharam antes da correção da validação. Nenhum desses quatro testes criou artefato. A política ZTE SSH continua manual, sem agenda automática. Não há migration.

## Código v2.6.12 — 05/12/2026

OLTs ZTE podem usar uma política única **ZTE SSH** (`ssh_pull/config`) sem restrição por modelo. O driver abre uma sessão SSH com chave confiada, executa `terminal length 0` e `show running-config`; paginação, saída incompleta e erros de CLI falham sem criar artefato. A validação da v2.6.12 exigia uma linha final `end`, que não aparece na C650 e foi corrigida na versão seguinte. C350M e C600 tiveram os comandos confirmados pelo operador. A política foi adicionada ao seeder para novas instalações e criada na instalação atual como **manual**, ativa, retenção de 30 dias, sem vínculo automático com equipamentos. Não há migration.

## Código v2.6.11 — 05/12/2026

O modal **FTP** em Ações da lista de equipamentos apresenta contexto do equipamento, situação da conta FTP e três passos resumidos. O botão abre o assistente existente; não há alterações nas credenciais, comandos ou fluxo de backup. Não há migration.

## Código v2.6.10 — 05/12/2026

A tela de edição de equipamento com assistente FTP apresenta as seis etapas em uma coluna lateral no desktop e em grade compacta no celular. O conteúdo da etapa ocupa a área principal com rolagem dentro do diálogo; o cartão de acesso recebeu um ícone. O fluxo e os comandos de integração não mudaram. Não há migration nesta atualização.

## Código v2.6.9 — 05/12/2026

O catálogo Huawei + Roteador inclui mais cinco variantes NE40E M/F documentadas na [página brasileira da Huawei](https://e.huawei.com/br/products/routers/ne40e) e completa as famílias NetEngine 8000/8000E relacionadas nas [páginas brasileiras da série 8000](https://e.huawei.com/br/products/routers/ne8000) e da [8000E](https://e.huawei.com/br/products/routers/ne8000e). O tipo Switch ganhou modelos de campus e data center documentados no [portal brasileiro de switches](https://e.huawei.com/br/products/switches). A linha AR não foi incluída, conforme pedido. O limite de sugestões visíveis passou a 60 para que os NE20E anteriores também apareçam ao abrir a lista. A página regional não confirma disponibilidade comercial de cada SKU. Não há migration nem mudança em backups existentes.

## Código v2.6.8 — 05/12/2026

O catálogo de modelos foi revisto nos 13 fabricantes. Foram acrescentados roteadores Huawei NE8000/8000E, NE40E e NE20E, Juniper MX2008/2010/2020, Cisco ASR 9000 selecionados e MikroTik L009/CCR anteriores. A revisão e os limites das sugestões estão em [catálogo de modelos](MODEL_CATALOG.md). Não há migration nem mudança em políticas, drivers ou backups existentes.

## Código v2.6.7 — 05/12/2026

O botão **Entrar** do login foi centralizado, recebeu largura intermediária e deixou de exibir a seta decorativa. Não há migration nesta atualização.

## Código v2.6.6 — 05/12/2026

A legenda abaixo da animação foi removida da página principal. O cabeçalho mostra “Central de backups” ao lado do selo “Online”. Não há migration nesta atualização.

## Código v2.6.5 — 05/12/2026

O selo visual da demonstração na página principal mostra “Online” ao lado do indicador verde. A legenda abaixo continua esclarecendo que os dados são simulados. Não há migration nesta atualização.

## Código v2.6.4 — 05/12/2026

A página principal apresenta notificações de backup sem mencionar o canal configurado e usa uma prévia com três telas de dados simulados, alternadas automaticamente a cada sete segundos. Há controles para escolher uma tela; a preferência de movimento reduzido desativa a alternância automática. O login omite a opção “Lembrar-me” e amplia a lista lateral de recursos, visível também em telas pequenas. Não há migration nesta atualização.

## Código v2.6.3 — 05/12/2026

O card de inventário da página principal usa o termo de provedores **POPs** e o explica como **pontos de presença**. Não há migration nesta atualização.

## Código v2.6.2 — 05/12/2026

O botão de entrada do login foi reduzido para acompanhar o tamanho do texto. Os símbolos decorativos do formulário foram substituídos por SVGs de chave e escudo; a API de leitura na página principal ganhou um ícone de integração. Não há migration nesta atualização.

## Código v2.6.1 — 05/12/2026

O login usa o mesmo estilo visual da página principal, com layout responsivo e acesso ao formulário de autenticação existente. A página principal substitui símbolos tipográficos pelos ícones SVG do painel e esclarece os textos do fluxo e da chamada final. Não há migration nesta atualização.

## Código v2.6.0 — 05/12/2026

A raiz `/` mostra uma apresentação pública do Backup Manager para visitantes, sem dados da instância. Usuários autenticados continuam direcionados ao dashboard, agora em `/dashboard`; `/login` mantém a autenticação existente e oferece retorno à página principal. O novo CSS público é servido pelo mesmo proxy da aplicação. Não há migration nesta atualização.

## Código v2.5.13 — 05/12/2026

Em **Configurações** e **Notificações**, os blocos de conteúdo iniciam recolhidos e abrem pelo título. O bloco com erro de validação abre automaticamente para mostrar o campo; em **Retenção de backups**, a prévia gerada também abre o bloco. Não há migration nesta atualização.

## Código v2.5.12 — 05/12/2026

A página **Artefatos de backup** lista somente arquivos com status **Disponível**; seus totais e paginação diminuem quando um arquivo é removido. O **Relatório de artefatos** já existente mantém o histórico e passa a mostrar data e motivo da remoção, inclusive por retenção automática. O botão **Histórico de removidos** abre esse relatório filtrado. Exclusões manuais continuam registradas na Auditoria geral. Em Configurações, a seção **Chave de recuperação da instância** recebeu textos e layout mais legíveis; em Notificações, **Cópia de backups no Telegram** recebeu o mesmo cuidado visual e fica recolhida até ser aberta. Na edição de usuários, **Permissões de acesso do operador** fica recolhida por padrão e usa a mesma tipografia dos demais títulos. Não há migration nesta atualização.

## Código v2.5.11 — 05/12/2026

A lista de artefatos apresenta apenas uma contagem por página: quando há paginação, usa o resumo do paginador; quando há uma única página, mantém o resumo simples. A exclusão física continua preservando o registro com status **Removido** para histórico e auditoria. Não há migration nesta atualização.

## Código v2.5.10 — 05/12/2026

Na lista de artefatos, **Ver** abre o artefato selecionado e leva a página diretamente ao painel de detalhes, inclusive em telas onde o painel aparece abaixo da tabela. A seleção pelo checkbox usa o mesmo destino; filtros e página são preservados. Não há migration nesta atualização.

## Código v2.5.9 — 05/12/2026

Ao abrir a edição de uma política pela lista, fechar o modal pelo X, por Cancelar, por Esc ou pela área externa retorna à lista de políticas na página de origem. A edição aberta diretamente continua na página de detalhes ao fechar o modal. Não há migration nesta atualização.

## Código v2.5.8 — 05/12/2026

Políticas de coleta SSH e envio FTP aceitam apenas artefato de configuração, conforme os fluxos implementados. O formulário orienta a escolha e o servidor rejeita combinações incompatíveis; o backup completo A10 continua binário. A política FTP da ZTE pode ter qualquer nome: a compatibilidade depende do método, do tipo de artefato, do agendamento e do equipamento. Não há migration nesta atualização.

## Código v2.5.7 — 05/12/2026

O método **Backup completo A10** não aparece ao criar uma política nova. Políticas A10 já cadastradas mantêm a opção na edição para preservar o método. A criação continua oferecendo SSH e FTP; nenhuma política existente foi alterada. Não há migration nesta atualização.

## Código v2.5.6 — 05/12/2026

O formulário **Nova política** não exibe mais modelos pré-definidos nem preenche nome, método, artefato, agendamento, horário ou retenção automaticamente. Os campos obrigatórios passam a exigir seleção ou preenchimento explícito. A edição preserva os valores salvos; escolher FTP ou A10 ainda aplica as restrições técnicas correspondentes. Não há migration nesta atualização.

## Código v2.5.5 — 05/12/2026

O catálogo foi revisado nos 13 fabricantes e ampliado com variantes C-DATA, ZTE, Parks 50048 e Juniper MX301. Avisos oficiais de fim de venda corrigem as etiquetas de A10, Cisco ASR 1000 e Hillstone E/E-Pro. A comparação VSOL China/global e Brasil está documentada em [catálogo de modelos](MODEL_CATALOG.md); não houve classificação de CRS3xx como descontinuado sem fonte oficial. No cadastro, o intervalo esperado do FTP começa preenchido com 24 horas; valores de equipamentos existentes permanecem preservados e Huawei de envio por mudança de configuração continua sem prazo forçado. Na tela de exclusão, o botão mostra “Excluir” e os cinco indicadores de impacto usam ícones do painel. Em Credenciais, o botão “Segurança SSH” saiu da coluna Ações; o diálogo continua acessível pelo resultado do teste SSH quando for preciso aprovar a chave observada. Não há migration nesta atualização.

## Código v2.5.4 — 05/12/2026

O catálogo MikroTik adiciona os roteadores RB450 e RB450G em Linhas anteriores e RB450Gx4 em Modelos atuais. A lista de switches CRS3xx foi ampliada com as variantes faltantes do catálogo atual, incluindo FiberBox Plus, netFiber 9 e netPower 15FR/16P pelos respectivos códigos CRS. O catálogo VSOL inclui as OLTs GPON, EPON, 10G/Combo PON, chassis e externa listadas pelo fabricante, além da V3600D8 em Linhas anteriores. Não há migration nesta atualização.

## Código v2.5.3 — 05/12/2026

O seletor de modelos passou a buscar Tipo e Fabricante no próprio formulário, com teste da separação entre Cisco ASR e Catalyst. O exemplo fixo CCR no campo Modelo foi substituído por texto neutro, evitando exibi-lo ao cadastrar um switch MikroTik. O catálogo acrescenta Cisco Nexus 3064PQ, Datacom EDD DM2104 e DM2106, Huawei OLTs MA5680T/MA5683T, switches S5732/S6720/S6730, OLTs FiberHome AN5116/AN5516 e roteadores Juniper MX anteriores. Ubiquiti saiu das opções de novos cadastros e do catálogo de modelos; registros anteriores continuam editáveis. Consulte [catálogo de modelos](MODEL_CATALOG.md). Não há migration nesta atualização.

## Código v2.5.2 — 05/12/2026

O catálogo ZTE inclui os nomes completos das OLTs C300/C320/C350 vendidas pela Multilaser PRO by ZTE e os switches ZXR10 5960-32DL/64DL do catálogo histórico. O catálogo Datacom inclui OLTs GPON/XGS-PON e switches de acesso, agregação e LAN. Juniper mostra sugestões apenas para roteadores. As listas respeitam o tipo OLT ou Switch. Os códigos comerciais e as fontes estão no [catálogo de modelos](MODEL_CATALOG.md). Não há migration nesta atualização.

## Código v2.5.1 — 05/12/2026

O catálogo de modelos OLT inclui mais opções GPON e EPON da VSOL, com modelos anteriores, e amplia as famílias FiberHome AN5000 e AN6000. Consulte [catálogo de modelos](MODEL_CATALOG.md) para as fontes e limites das etiquetas de ciclo de vida. Não há migration nesta atualização.

## Código v2.5.0 — 05/12/2026

A tela de exclusão de equipamento recebeu um layout com resumo dos vínculos, separação entre dados removidos e preservados, estado pendente e confirmação clara. O campo Modelo agora filtra sugestões por fabricante e tipo, inclusive variantes de uma família como MikroTik CCR1036, e aceita digitação livre. O catálogo inicial cobre os fabricantes do painel e inclui modelos já cadastrados na instância; veja [catálogo de modelos](MODEL_CATALOG.md). Não há migration nesta atualização.

## Código v2.4.0 — 05/12/2026

Inclui exclusão completa de equipamentos substituídos, com confirmação pelo nome, revogação FTP antes da remoção, limpeza dos dados vinculados e auditoria específica, além do indicador de tamanho dos backups locais disponíveis em Saúde do sistema. Veja [exclusão completa](DEVICE_PURGE.md). O procedimento exige a migration `2026_12_05_000001_create_device_purge_requests_table`; nenhum equipamento real deve ser excluído para validar a instalação.

## Publicação do código v2.0.3 — 05/12/2026

O administrador agora escolhe as permissões operacionais de cada usuário com perfil Operador por meio de caixas em Usuários. A nova coluna JSON é opcional: contas antigas conservam os acessos anteriores até serem editadas. O painel inicial permanece disponível. As ações administrativas, inclusive usuários, configurações e exclusões definitivas, continuam exclusivas do Administrador. A suíte Laravel passou com 556 testes e 3.916 asserções em ambiente SQLite isolado. Na instância atual, o dump pré-migração `system-backup-20261205112121.dump` teve tamanho e SHA-256 conferidos, a migração foi aplicada e `system:recovery-check` retornou HEALTHY; o login HTTPS respondeu 200.

## Publicação do código v2.0.2 — 05/12/2026

O favicon SVG e ICO substitui o arquivo ICO vazio e usa o escudo e o banco de dados da identidade visual do painel. A marca "BM" da barra lateral também foi trocada pelo ícone. Na instância atual, a rota de download da APP_KEY da v2.0.1 está carregada e a pasta privada de recuperação foi criada com permissões 0700/0600. A guarda externa da chave continua sendo responsabilidade do operador.

## Publicação do código v2.0.1 — 05/12/2026

Esta atualização acrescenta em Configurações o download da APP_KEY da própria instância, restrito ao administrador, com confirmação de senha, HTTPS e auditoria. O instalador prepara uma pasta privada com a chave de cada cliente. Quatro testes específicos passaram (19 asserções); Pint, sintaxe do instalador e `git diff --check` passaram. A cópia baixada precisa ser guardada fora do servidor; a pasta local não substitui essa guarda.

## Publicação do código v2.0.0 — 05/12/2026

O código foi preparado para a tag `v2.0.0`, com `VERSION=2.0.0` e checkout limpo antes da alteração de versão. Passaram 549 testes Laravel (3.874 asserções) em SQLite de teste, 135 testes Python no ambiente virtual do motor e 21 testes do administrador FTP com os arquivos atuais em contêiner efêmero. `docker compose config --quiet`, a sintaxe dos scripts de instalação/atualização/backup e `git diff --check` também passaram. O estado atual do sistema mostrou `system:recovery-check` saudável, fila vazia, nenhum equipamento em atenção e nenhuma migração pendente; `worker=unknown` indica apenas ausência de execução em andamento.

Esta publicação identifica o **código**, não aprova automaticamente a instalação de um cliente. A guarda externa da `APP_KEY`, do dump, dos artefatos e da configuração, assim como um ensaio de restauração independente, ainda não foram verificados. O último dump encontrado no diretório local é de 31/10/2026; não há timer de backup automático do próprio V2 ativo neste host. Antes de considerar qualquer instância pronta para produção, confirme cópias atuais fora do servidor e uma restauração de teste. Cada cliente deve receber uma `APP_KEY` própria. As seções datadas abaixo são registros históricos e não descrevem o estado atual da release.

## Rechecagem de 31/10/2026

Esta rechecagem atualiza o estado dos itens históricos abaixo sem transformar o checkout `2.0.0-dev` em release. Na instância atual, o índice `backup_executions_ftp_account_id` e a migração de avatar de 27/10 estão aplicados; não há migração pendente. O contêiner da aplicação usa PHP 8.4.27, e o Nginx interno está publicado somente em `127.0.0.1:8081`. `system:recovery-check` retornou `healthy`; `engine:health` retornou `unknown` apenas porque o worker estava ocioso, com os demais checks saudáveis, fila vazia e retenção executada.

Um dump local do PostgreSQL foi gerado após a migração em 31/10/2026, com tamanho e SHA-256 conferidos e estrutura legível por `pg_restore --list`. O operador confirmou que retirou uma cópia da APP_KEY ativa; a pasta temporária local foi removida. A guarda efetiva em cofre externo ainda não foi verificada. A cópia externa do dump e dos artefatos, bem como um ensaio de restauração em destino independente, também não foram confirmados. Nenhum timer ativo de backup externo da V2 foi identificado; a unidade de sincronização encontrada pertence à instalação local antiga e está desativada. O checkout contém alterações de avatares e documentação sem commit. A migração de avatar passou no teste específico (5 testes, 89 asserções); a suíte Laravel completa passou com 549 testes e 3.874 asserções em SQLite em memória. Os gates históricos a seguir descrevem o estado de 28/09 e não devem ser usados isoladamente para avaliar a instância atual.

Data: 28/09/2026. HEAD inicial: `2add72364cddad73d9429d52171992af2e0d8a0d`.
**NOT READY para `v2.0.0`: correções preparadas e homologadas, ativação real e
custódia externa ainda sem confirmação.** Esta seção substitui os gates do
RELEASE-1; não confundir código pronto com deployment aprovado.

Base: [CORE_STATUS.md](CORE_STATUS.md), [PERFORMANCE_BASELINE.md](PERFORMANCE_BASELINE.md),
[DISASTER_RECOVERY.md](DISASTER_RECOVERY.md) e [UPGRADE.md](UPGRADE.md).
Sem feature nova, tuning, tag ou push.

## Blockers e estado atual

| Blocker | Classificação | Evidência / próxima ação |
| --- | --- | --- |
| Migration/índice | **PENDENTE MANUAL** | Única pendente: `2026_09_27_000001_add_missing_index_to_backup_executions_ftp_account_id`; esperada, up/down passaram em SQLite e PostgreSQL isolado; comando limitado por --path preparado abaixo |
| PHP-FPM/storage | **PENDENTE MANUAL** (correção preparada) | Pool candidato UID 65534/grupo 33 passou na sintaxe e leitura/escrita controlada; app real ainda usa UID 33 até recriação autorizada |
| Backend 8081 | **PENDENTE MANUAL** (correção preparada) | Quem publica é o container nginx; Compose agora usa `127.0.0.1:8081:80`; binding real ainda 0.0.0.0/:: até recriação autorizada |
| Redirect V1 | **PENDENTE MANUAL** | Candidato versionado transfere somente porta 80 para URL V2 :8443, preservando V1 :443; URL final e instalação/reload aguardam confirmação |
| Headers/cookies | **RESOLVIDO em código/testes; PENDENTE MANUAL na ativação** | Proxy restrito por subnet, headers normalizados, cookies explicitamente Secure/HttpOnly/Lax e proxy com nosniff/referrer/frame policy/CSP compatível; falta aplicar Compose e proxy do host |
| Backup pré-release | **PENDENTE MANUAL** | Script existente preservado; custom dump sintético, manifesto/hash/tamanho e pg_restore --list passaram; backup real exige autorização |
| APP_KEY/config/artifacts/FTP externos | **PENDENTE EXTERNO** | Chave presente, recovery-check HEALTHY, fingerprint abaixo; operador precisa confirmar cofre/cópias independentes; nada foi copiado automaticamente |

## READY — correções e testes preparados

- PHP-FPM usa `docker/php/storage-pool.conf`: user=nobody (65534),
  group=www-data (33). Mesma identidade dona dos artifacts, grupo do runtime
  Laravel (logs/views/sessões/cache existentes também conferidos como writable).
  Mantém diretórios 0700 e arquivos 0600 existentes e novos, sem
  chmod 777, ACL global ou chown/chmod recursivo de dados reais. App continua
  com código e FTP montados RO, storage/cache Laravel RW e backups RW para
  as ações autorizadas; engine/scheduler não mudam de identidade. Compartilhar
  o UID entre app/engine é intencional: app precisa verificar/download e
  excluir artifacts autorizados; engine precisa publicá-los. Containers e
  mounts continuam sendo a barreira de acesso ao FTP/código.
- Probe no storage real, mas **somente fixtures exclusivas** `.release-1-1-UUID`:
  UID 65534:33 escreveu/leu, engine escreveu/leu, runtime Laravel acessível;
  diretório e arquivos temporários removidos. Nenhum artifact registrado
  foi lido, alterado ou removido nesse probe. Pool real ainda não ativado.
- Backend 8081 limitado ao loopback IPv4 no Compose; proxy do host já usa
  `127.0.0.1:8081`. Nenhuma publicação IPv6 prevista. Postgres/Redis continuam
  sem portas publicadas; sem mudança de firewall ou certificado.
- `TRUSTED_PROXIES` deixa de ser `*`. Compose usa
  `BACKUP_TRUSTED_PROXIES`, default `172.18.0.0/16`, conferido por inspeção
  Docker. Bootstrap admite esse subnet e loopback como fallback; configurar
  a variável se a rede Docker mudar. Confia somente For/Proto/Port,
  não em X-Forwarded-Host ou Forwarded. Referência:
  [Laravel — trusted proxies](https://laravel.com/docs/13.x/requests#configuring-trusted-proxies).
- Proxy candidato `docker/nginx/host-v2.conf` usa Host/HTTPS/port 8443
  canônicos, sobrescreve X-Forwarded-For com o IP observado e remove headers
  Forwarded/X-Forwarded-Host enviados pelo cliente. TLS existente preservado.
- Compose define SESSION_SECURE_COOKIE=true, SESSION_HTTP_ONLY=true,
  SESSION_SAME_SITE=lax. Login/logout em HTTPS :8443, sessão segura e CSRF
  válido/missing foram testados no kernel Laravel com bases sintéticas.
- Proxy adiciona X-Content-Type-Options=nosniff,
  Referrer-Policy=strict-origin-when-cross-origin, X-Frame-Options=SAMEORIGIN
  e CSP `frame-ancestors 'self'`. Essa CSP não restringe scripts/estilos
  existentes. HSTS **não habilitado**: é política do host inteiro, não de
  :8443. Enquanto :443 servir V1, upgrade automático do navegador para :443
  pode contornar o redirect V2; a política fica diferida para o cutover do domínio.
- `nginx -t` do candidato com V1 :443 preservado passou. Proxy real isolado
  em loopback 58080/58443 com backend sintético passou: redirect preserva
  path/query; HTTPS/TLS verificado, headers corretos e spoofing descartado.
  Ambos os processos sintéticos foram encerrados; nginx real não recarregado.

## Comandos reais — somente após confirmação explícita

Executar da raiz `/opt/backup-manager-v2`. Não usar um `migrate --force`
sem --path; não executar down/rollback no PostgreSQL real nesta fase.
Nenhum comando mutável desta seção foi executado sem confirmação.

### 1. Custódia e backup, antes de migration/recriação

Confirmar APP_KEY exata em cofre fora do host e cópias protegidas/off-host de
config, artifacts, ftp-data e ftp-db. O dump não inclui esses volumes ou a
chave. Não gerar outra chave nem copiá-la junto do dump.

```bash
umask 077
bash scripts/system-backup.sh
```

O diretório `database/backups/` continua ignorado pelo Git. O script gera
`.dump` custom e `.manifest.json`, SHA-256, tamanho, commit e fingerprint.
A validação sintética também confirmou novos arquivos em modo 0600 sob
umask 077. Dumps antigos 0644/0664 não foram modificados ou removidos.
Após gerar o novo par, validar **esse par específico**, não um dump antigo:

```bash
python3 - <<'PY_VERIFY'
from pathlib import Path
import hashlib, json, subprocess
root = Path('database/backups')
manifest = max(root.glob('system-backup-*.manifest.json'), key=lambda p: p.stat().st_mtime_ns)
record = json.loads(manifest.read_text())
name = record['dump_file']
assert Path(name).name == name and name.startswith('system-backup-') and name.endswith('.dump')
dump = root / name
with dump.open('rb') as stream:
    assert stream.read(5) == b'PGDMP'
assert dump.stat().st_size == record['size_bytes'] > 0
with dump.open('rb') as stream:
    assert hashlib.file_digest(stream, 'sha256').hexdigest() == record['sha256']
assert record['app_key_fingerprint_sha256_16'] == '8f5f636f698c8ac6'
with dump.open('rb') as stream:
    subprocess.run(['docker', 'compose', 'exec', '-T', 'postgres', 'pg_restore', '--list'], stdin=stream, stdout=subprocess.DEVNULL, check=True)
print('Backup custom, manifesto/checksum/tamanho e fingerprint conferidos.')
PY_VERIFY
```

Se a chave/fingerprint mudar, parar e investigar; não editar o manifesto para
aceitar uma chave diferente. Não se executa restore para verificar o dump.

### 2. Somente a migration esperada

```bash
docker compose exec -T app php artisan migrate --database=pgsql --path=database/migrations/2026_09_27_000001_add_missing_index_to_backup_executions_ftp_account_id.php --force --no-interaction
docker compose exec -T app php artisan migrate:status --no-interaction
```

`up()` cria `backup_executions_ftp_account_id_index`; `down()` remove apenas
esse índice. Não muda rows/schema de negócio. CREATE INDEX normal pode
bloquear escritas; escolher janela e revisar atividade antes da autorização.
Reversibilidade e preservação de execução queued foram testadas em ambos os
bancos; --path rollback/up também passaram em PostgreSQL isolado.

### 3. Ativar pool, cookies e binding de backend

```bash
docker compose config --quiet
docker compose up -d --no-deps app nginx
```

Recria somente containers que precisarem da configuração nova; possível
interrupção curta de HTTP. Não reinicia engine/scheduler/FTP/DB/Redis.
Não usar restart como substituto: ele não atualiza env, mounts ou portas.
Sem config cache observado nesta instância; se aparecer cache antes da
aplicação, revisar atualização controlada antes de prosseguir.
Verificar pool por `/proc`/conf, cookies efetivos e probe temporário com o
**usuário real** PHP-FPM, além de download com fixture sintética. Inspecionar
binding 127.0.0.1 e ausência de [::]/0.0.0.0; não alterar firewall.

### 4. Instalar proxy candidato, somente após confirmar URL V2 :8443

Os caminhos reais dos sites são `/etc/nginx/sites-available/backup-manager-v2.conf`
e `/etc/nginx/sites-available/backup-manager-local.conf`, com symlinks já
presentes em sites-enabled. Fazer snapshot protegido dos dois arquivos antes
de editá-los. Instalar `docker/nginx/host-v2.conf` no site V2; remover **somente**
o primeiro bloco de porta 80 do site V1, cujo redirect hoje é:
`return 301 https://backup.trevizamnetwork.com.br$request_uri;`.
O servidor V1 porta 443 deve permanecer byte-for-byte. Não manter dois blocos
com mesmo server_name/porta 80; candidato testado já considera essa remoção.

```bash
sudo python3 - <<'PY_HOST'
from pathlib import Path
import datetime, os, shutil
os.umask(0o077)
v1 = Path('/etc/nginx/sites-available/backup-manager-local.conf')
v2 = Path('/etc/nginx/sites-available/backup-manager-v2.conf')
old = '''server {
    listen 80;
    listen [::]:80;
    server_name backup.trevizamnetwork.com.br;

    return 301 https://backup.trevizamnetwork.com.br$request_uri;
}

'''
text = v1.read_text()
assert text.startswith(old), 'Config V1 mudou: parar e revisar, sem escrever.'
candidate = Path('docker/nginx/host-v2.conf')
assert candidate.is_file()
snapshot = Path('/etc/nginx') / ('release-1-1-' + datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%d%H%M%S'))
snapshot.mkdir(mode=0o700)
for source in [v1, v2]:
    shutil.copyfile(source, snapshot / source.name)
    (snapshot / source.name).chmod(0o600)
shutil.copyfile(candidate, v2)
v1.write_text(text[len(old):])
print('Snapshot:', snapshot)
PY_HOST
sudo nginx -t
sudo systemctl reload nginx
```

Se nginx -t falhar, restaurar os dois snapshots e não recarregar. Validar
HTTP→HTTPS :8443 em uma etapa, login/logout, path/query, URLs/form actions,
Secure/HttpOnly/Lax, headers e ausência de loop. :443 continua servindo V1.
Não emitir/reconfigurar certificados. Se a URL oficial passar a ser :443,
revisar candidato e novos testes antes de qualquer aplicação.

## APP_KEY / health / recheck

Fingerprint atual não reversível: **`8f5f636f698c8ac6`**. Valor da APP_KEY não
impresso/copiado. `system:recovery-check` HEALTHY sob CLI root confirma formato,
DB/schema/storage/config, mas não comprova custódia externa ou acesso do pool
real. Dados reais nunca foram alterados para forçar health HEALTHY.

Recheck atual (antes da ativação): migration ainda pendente;
engine:health/diagnose **UNKNOWN**, 13 HEALTHY e 2 UNKNOWN (worker ocioso,
retention nunca executada); zero WARNING/CRITICAL nativos. Retention continua
desabilitada, thresholds/timeouts/performance inalterados. A leitura de
storage por root não resolve o gate de ativação do pool.
Após operações autorizadas, repetir migrate:status, engine:health,
engine:diagnose, recovery-check, storage/pool, downloads, smoke HTTP/RBAC,
FTP/receipts, reports/CSV e audit. UNKNOWN legítimo permanece UNKNOWN.

## Testes finais

| Verificação | Resultado |
| --- | --- |
| Laravel SQLite completo | 364 testes, 2.218 assertions, passou |
| Laravel PostgreSQL isolado completo | 364 testes, 2.225 assertions, passou |
| Python completo | 103 testes, passou |
| ftp-admin completo | 16 testes, passou, sem skips |
| PureDB integração | Login/chroot/upload sintético/limite/rotação/desativação passaram |
| Migration up/down | SQLite e PostgreSQL; índice e dados conferidos; --path CLI testado no PG isolado |
| php -l / py_compile | 151 PHP / 35 Python, passou |
| Pint / git diff --check | PHP alterado formatado; diff sem erros |
| Secret scan | Zero matches com secrets reais do .env; único marcador de chave privada é fixture truncada conhecida |
| Backup sintético | Custom dump/manifesto/checksum/tamanho/0600 e pg_restore --list passaram |
| Proxy / FPM candidatos | Sintaxe e testes isolados/controlados passaram |

Laboratório `/tmp/bm-release-1-1`, PostgreSQL exclusivo com socket Unix/porta
lógica 55434, sem TCP; data_directory conferido antes de migrations/dump.
Bancos, APP_KEY, caches, views e storage das suítes são sintéticos. PHP CLI
8.4.23 versus produção 8.4.25; Paramiko host 3.5.1 versus engine 4.0.0,
mesmas limitações de equivalência do RELEASE-1. Nenhum hardware usado.
Evidência local: logs/JUnit, migration-up-down.log, backup-harness,
proxy-test/result.json, fpm-test.log e secret-scan.json nesse laboratório.

## WARNINGS / PÓS-RELEASE / V2.1

Mantidos warnings de worker ocioso/retention nunca executada, FTP sem TLS,
faixa passiva de firewall maior que perfil V2, seis containers sem healthcheck
Docker e commit desconhecido em diagnose. Não são convertidos em HEALTHY.
Após release: monitorar capacidade/freshness/receipts e ensaiar DR autorizado
em destino independente. UI restante e dívida P2 ficam depois; V2.1 mantém
escopo futuro do CORE_STATUS, sem novos recursos/tuning nesta fase.

## Git / integridade / decisão

Stage nominal, sem add . / add -A. Alterações preexistentes preservadas e
fora dos commits: AGENTS, trecho MikroTik de CORE_STATUS, DR/UPGRADE/UI,
script de backup, três imagens removidas e IDEIAS_FUTURAS não rastreado.
Corrigir código/config não limpa automaticamente esse worktree.
Código/config/testes: `2ea1451` — `fix: remove bloqueios finais de producao`.
Documentação em commit separado `docs: atualiza checklist final de release`.
**READY somente após ativação técnica comprovada, backup real validado e
confirmação da custódia externa obrigatória. Sem isso: NOT READY, sem tag.**
Confirmado até aqui: nenhum equipamento real alterado; nenhum backup/artifact
real removido; nenhum segredo exposto; nenhuma migration/recriação/reload/
firewall/certificado/restore real executado sem autorização; nenhum push.
