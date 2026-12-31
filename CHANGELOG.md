# Histórico de versões

As [tags do repositório](https://github.com/TrevizamNetwork001/backup-manager-v2-/tags) identificam o código publicado. Este arquivo é um resumo para leitura rápida; o [checklist de produção](docs/RELEASE_CHECKLIST.md) traz os detalhes e os cuidados de atualização. Publicar uma tag não atualiza automaticamente uma instalação de cliente.

## v2.6.141 · 31/12/2026

- O backup dos dados do painel no MEGA reúne alterações comuns e envia no horário configurado, no máximo uma vez por dia e somente quando houver mudanças. Uma alteração isolada de avatar não dispara envio.
- Alterações de usuários, permissões, credenciais e tokens de API, além da exclusão de equipamento, antecipam a cópia após alguns minutos de estabilização. O botão de cópia manual continua disponível.
- O horário diário volta a ser configurável na tela do MEGA. Uma migração aditiva registra a assinatura das alterações urgentes; a primeira execução após atualizar ajusta a assinatura anterior sem criar uma cópia extra quando os dados não mudaram.
- O backup do sistema continua sendo um dump criptografado do banco. Ele inclui a escolha e o caminho do avatar cadastrados no banco, mas não os arquivos de fotos enviados para o armazenamento local.

## v2.6.140 · 31/12/2026

- As mensagens de início e conclusão do backup externo no MEGA identificam o conteúdo: dados do painel ou os equipamentos enviados. Em lotes com vários equipamentos, a mensagem resume os nomes e a quantidade; falhas também mostram qual conteúdo não foi concluído.
- O envio das 07:10 de 31/12 na homologação foi uma cópia dos dados do painel. A melhoria altera somente as notificações; não modifica os arquivos locais ou remotos, o agendamento e a retenção.

## v2.6.139 · 28/12/2026

- A tela de exclusão de equipamento permite digitar a confirmação enquanto confere a conta FTP, atualiza o estado automaticamente e informa quando a remoção termina.
- Ao excluir um equipamento, é possível marcar **Apagar também do MEGA** para remover as cópias verificadas daquele equipamento na conta conectada. A opção vem desmarcada; as cópias externas são preservadas por padrão. Exclusões anteriores não são alteradas.
- A remoção espera a revogação da conta FTP e o fim das execuções; erros de acesso ao MEGA deixam a exclusão pendente para nova tentativa. A conclusão gera um aviso específico de equipamento excluído quando a categoria correspondente do Telegram está ativa.
- Ao esvaziar a lista de IPs permitidos da API e salvar, a integração é desativada. Mensagens de validação da API indicam o requisito ausente.
- Migration aditiva para registrar a escolha de exclusão no MEGA nas solicitações pendentes. Sem alteração das cópias já armazenadas, da criptografia ou dos arquivos de outros equipamentos.

## v2.6.138 · 24/12/2026

- A comparação das OLTs ZTE também desconsidera a data e hora geradas na linha `timestamp_write`, observada na C320. Os textos originais continuam visíveis e mudanças reais de configuração continuam destacadas.
- Sem alteração dos backups armazenados, do banco ou do recebimento FTP.

## v2.6.137 · 24/12/2026

- Na comparação da ZTE C600, ignora somente o horário gerado na linha `++configsave`; alterações reais de configuração continuam destacadas.
- Na ZTE C350M, separa o histórico de `patch.cfg`, `startrun.dat` e `startrun.sav`. Ao abrir um conjunto FTP completo, a comparação usa o `startrun.sav` com a versão anterior do mesmo arquivo, evitando comparar a lista de patches com a configuração inteira.
- Os arquivos originais permanecem intactos. Sem migração de banco ou alteração no recebimento FTP.

## v2.6.136 · 24/12/2026

- Permite comparar a configuração textual `startrun_tmp.dat` dentro de ZIPs enviados por OLTs ZTE, como a C600. O arquivo auxiliar do ZIP é ignorado na comparação.
- Mantém as verificações de integridade, limite de tamanho e rejeição de conteúdo não textual. Os arquivos originais não são alterados; sem migração de banco.

## v2.6.135 · 24/12/2026

- Corrige a comparação dos ZIPs Huawei VRP cujo `vrpcfg.cfg` termina com um byte NUL, como os backups do switch S6730. Somente esse terminador é ignorado na leitura; bytes NUL no meio continuam bloqueados.
- Preserva os ZIPs originais, os hashes e a verificação de integridade. Sem migração ou alteração dos backups armazenados.

## v2.6.134 · 23/12/2026

- Usa uma única mensagem curta quando não há mudança na configuração: “Sem alterações de configuração entre os backups”. Remove a explicação adicional sobre horários automáticos.
- Substitui a v2.6.133 antes de ela entrar no canal `--latest`. Apenas texto da interface e testes; sem alteração dos backups ou do banco.

## v2.6.133 · 23/12/2026

- Simplifica a mensagem exibida quando backups MikroTik ou FiberHome diferem apenas no horário de geração do arquivo: “O backup foi gerado em outro horário, mas a configuração do equipamento não mudou.”
- Apenas texto da interface; sem mudança na comparação, nos backups, no banco ou nas imagens Docker.

## v2.6.132 · 23/12/2026

- Compara arquivos de configuração Huawei em texto mesmo quando chegaram com extensão `.zip`; ZIPs verdadeiros continuam usando o `.cfg` interno, e arquivos binários continuam fora do diff.
- Retira uploads FTP temporários do histórico textual de arquivos normais, evitando que um binário `DBv2` interrompa a sequência de versões.
- A [reavaliação dos nove pares antigos](docs/AUDIT_CONFIG_DIFF_2026-12-23.md) identificou cinco pares textuais iguais, dois com conteúdo diferente e dois ligados a um upload temporário binário. Sem migração, alteração de backups ou imagens Docker.

## v2.6.131 · 23/12/2026

- Evita falso positivo na comparação FiberHome quando apenas `!complieTime`, `!@@@@save time` ou a quebra de linha final mudam. O restante da configuração continua sendo comparado.
- A mensagem de configuração igual com horário diferente passa a servir tanto para FiberHome quanto para MikroTik.
- Registra a [auditoria dos históricos de configuração](docs/AUDIT_CONFIG_DIFF_2026-12-23.md). Sem migração, alteração dos backups ou reconstrução de imagens Docker.

## v2.6.130 · 23/12/2026

- Ignora apenas a data e hora do cabeçalho gerado pelo export do MikroTik ao comparar configurações. Os arquivos originais continuam visíveis e disponíveis; alterações reais na configuração ou na versão do RouterOS ainda aparecem nas diferenças.
- O caso dos artefatos #1188 e #1206 agora informa que não houve alteração na configuração, embora os horários das capturas sejam distintos.
- Sem migração, mudança dos backups ou reconstrução de imagens Docker.

## v2.6.129 · 23/12/2026

- Exibe versões textuais legíveis de qualquer fabricante lado a lado, com a data de cada backup e uma terceira seção para as diferenças. A legenda distingue linhas removidas do backup anterior e linhas adicionadas no atual.
- Em OLTs, abrir o histórico de um `.dat` binário leva automaticamente à configuração textual mais recente do mesmo equipamento e política, quando disponível.
- Move a lista de versões para uma grade compacta acima da comparação, dando largura total aos dois arquivos.
- Sem migração, alteração dos backups ou reconstrução de imagens Docker.

## v2.6.128 · 23/12/2026

- Separa os arquivos binários `.dat` das configurações em texto no histórico Huawei. A página do `.dat` explica a limitação e oferece acesso ao histórico textual do mesmo equipamento; os `.txt` são comparados com o `.txt` anterior.
- Corrige o caso observado no artefato #1209 sem alterar os arquivos de backup, o banco ou as imagens Docker.

## v2.6.127 · 23/12/2026

- Novos tokens de integração passam a ter acesso de leitura à API completa e duração permanente. A tela cria o token sem pedir escopo ou validade, lista apenas o nome da aplicação e organiza os botões de ação. Tokens existentes continuam com as permissões e validades originais.
- A [wiki da API](docs/WIKI_API.md) reúne autenticação, consultas, downloads, exemplos e cuidados de uso.
- A comparação de configurações SSH e FTP destaca linhas adicionadas e removidas entre capturas consecutivas; quando não há diferença, informa isso claramente.
- A notificação de limpeza local informa a quantidade de backups removidos sem a frase “Nenhuma ação é necessária”.
- Sem migração de banco, alteração de artefatos de backup ou mudança na infraestrutura Docker.

## v2.6.126 · 22/12/2026

- Apresenta as permissões do Operador em grupos, com descrição e controle visual à direita de cada função. As escolhas continuam sendo aplicadas somente ao salvar o usuário.
- Sem mudança nas regras de acesso, no banco ou nos backups. A view Blade compilou e os 26 testes de usuários passaram (139 asserções).

## v2.6.125 · 18/12/2026

- Ajusta o bloco “Status dos equipamentos” no dashboard para manter “Ativos sem falha” e “Falha no backup” em uma linha em notebooks com larguras diferentes. Nas faixas estreitas, a legenda fica abaixo do gráfico circular.
- Sem migração ou alteração de dados. Inclui as melhorias da v2.6.124; o canal recomendado só deve ser alterado após validar o ajuste visual.

## v2.6.124 · 18/12/2026

- Harmoniza o visual das páginas de equipamentos, credenciais, políticas, usuários, sites, relatórios, execuções e detalhes de artefatos após revisão em homologação. Mantém os fluxos aprovados e restaura o visual anterior nos pontos rejeitados.
- Aceita senha de 8 caracteres na redefinição por administrador, com letra, número e caractere especial, igual ao cadastro de usuário.
- Sem migração ou alteração dos backups. PHPUnit: 692 testes, 5.072 asserções, 1 teste ignorado; Pint passou.

## v2.6.123 · 18/12/2026

- Mostra os ícones oficiais da A10 Networks e da Intelbras ao lado do fabricante na tabela de artefatos. O nome permanece visível; não há alteração em dados ou backups. Datacom mantém a sigla DC porque o favicon com o nome completo fica ilegível nesse espaço.

## v2.6.122 · 18/12/2026

- Atualiza Laravel, Symfony, Guzzle e dependências PHP para versões sem avisos no `composer audit` da release. Atualiza a base PHP para 8.4.29 e o Nginx interno para 1.30.9 com pacotes Alpine corrigidos. As imagens Debian passam a instalar atualizações disponíveis durante o build.
- Limita tentativas de login também por conta, independentemente do IP de origem, para reduzir tentativas distribuídas. O limite temporário é auditado. MFA permanece fora desta release.
- O instalador e as atualizações que alteram infraestrutura buscam bases e imagens atualizadas; atualizações só de código continuam reutilizando imagens. Consulte [a revisão de segurança](docs/SECURITY_REVIEW_2026-12-18.md) para evidências e riscos remanescentes.
- O Paramiko 4 permanece para preservar o backup de MikroTik que depende de `ssh-rsa`. A atualização para Paramiko 5 falhou no laboratório para esse equipamento; o aviso de baixa severidade correspondente continua registrado até a modernização do SSH.

## v2.6.121 · 18/12/2026

- Alinha os painéis “Backups armazenados” e “Alertas e atenção” na mesma linha e altura na Saúde do sistema. “Saúde dos serviços” fica abaixo, com os componentes distribuídos em duas colunas em telas largas. Sem mudança em dados ou backups.

## v2.6.120 · 18/12/2026

- Acrescenta logos locais para C-DATA, Cisco, FiberHome, Hillstone, Juniper, Parks, VSOL e ZTE na identificação de fabricantes dos artefatos. Huawei e MikroTik continuam com seus ícones; A10 Networks, Datacom e Intelbras mantêm siglas legíveis.
- Substitui os avatares Flor e Robô por Gato e Pica-pau. Os identificadores internos permanecem iguais para preservar os perfis já configurados. Sem migração ou alteração de backups.

## v2.6.119 · 18/12/2026

- Ao selecionar no `upgrade.sh` uma versão que já está instalada, o menu informa que não é necessário atualizar e encerra sem backup ou reconstrução. O `update.sh` usa a mesma mensagem no caso equivalente.

## v2.6.118 · 18/12/2026

- O atualizador reutiliza as imagens Docker existentes quando os arquivos usados na construção não mudaram, acelerando releases só de código ou interface. Continua reconstruindo quando a infraestrutura muda ou falta uma imagem local. O pedido de confirmação agora fala em atualização. A primeira atualização para esta versão ainda usa o script anterior; o caminho rápido vale a partir dos upgrades seguintes.

## v2.6.117 · 18/12/2026

- Restaura o layout de Fabricante da v2.6.115 na página de artefatos após avaliação visual em homologação. Não altera backups nem banco de dados.

## v2.6.116 · 18/12/2026

- Exibe o nome do fabricante antes do ícone e compacta a coluna na tabela de artefatos, aproximando o espaçamento da v2.6.78 sem cortar os nomes A10 Networks e FiberHome.

## v2.6.115 · 18/12/2026

- Reduz o espaço entre Fabricante e Tipo na tabela de artefatos, mantendo os nomes "A10 Networks" e "FiberHome" em uma linha.

## v2.6.114 · 18/12/2026

- Moderniza a seção de restauração do sistema com etapas claras, destaque para a validação do arquivo e confirmação da substituição. Na Auditoria, e-mails longos passam a quebrar dentro da coluna Conta para aparecerem completos.

## v2.6.113 · 18/12/2026

- Amplia a coluna Fabricante em Artefatos para mostrar "A10 Networks" e "FiberHome" completos ao lado dos identificadores visuais, sem quebrar as últimas letras em outra linha.

## v2.6.112 · 18/12/2026

- Reserva espaço suficiente para o nome do fabricante na tabela de artefatos e impede que “FiberHome” quebre as últimas letras em outra linha. Nomes personalizados maiores ficam em uma linha com título completo ao passar o mouse.

## v2.6.111 · 18/12/2026

- A coluna Fabricante em Artefatos mostra um identificador visual ao lado do nome. Huawei e MikroTik usam ícones locais; A10 Networks, FiberHome e VSOL usam siglas compactas enquanto não houver arquivos de logo aprovados. O mesmo visual aparece nos detalhes do artefato. A mudança não altera backups nem banco de dados.

## v2.6.110 · 18/12/2026

- Corrige um ciclo de cópias do sistema no MEGA: os marcadores temporários dos avisos de início e fim deixam de contar como alteração dos dados do painel. Uma cópia concluída não cria outra cópia por causa do próprio aviso.
- O Telegram envia um aviso ao iniciar o backup externo e outro ao concluir, indicando sucesso ou falhas e o motivo conhecido. O aviso separado de falha individual é retirado para evitar uma terceira mensagem do mesmo lote.
- O token do bot salvo aparece mascarado com bolinhas em Notificações; a página continua sem incluir o valor real do segredo até que o administrador use a ação de revelar.

## v2.6.109 · 18/12/2026

- Traduz o novo indicador de memória para “Memória” no diagnóstico e na página de saúde do sistema, com o ícone correspondente.

## v2.6.108 · 18/12/2026

- Remove do Telegram o alerta por quantidade de backups na fila. Backups agendados no mesmo minuto não devem ser tratados como falha; alertas de motor parado, agendador atrasado e execuções travadas continuam ativos.
- O diagnóstico da fila passa a observar a espera mais longa de uma execução pendente ou enfileirada: atenção após 10 minutos e crítico após 30 minutos. A quantidade continua visível no diagnóstico. Retentativas em espera têm verificação própria.
- O Telegram avisa quando a memória da VM alcança 90% de uso (crítico em 95%) ou o disco dos backups alcança 85% (crítico em 90%). O aviso de limpeza por retenção esclarece que as remoções seguiram os limites configurados e quando não há ação necessária.
- Em Notificações, seis categorias de avisos podem ser ligadas ou desligadas separadamente; todas começam ligadas. Alertas de equipamento mostram o último backup válido e a normalização explica qual alerta terminou. O resumo diário omite linhas de problema com valor zero.
- O MEGA avisa quando um lote de cópias começa e termina. Falhas individuais só geram aviso após esgotadas as tentativas ou quando não há recuperação automática; a mensagem informa o motivo conhecido. Uma migration aditiva guarda as preferências e o progresso dos avisos por lote.

## v2.6.107 · 17/12/2026

- Em Configurações, administradores podem enviar uma cópia `.bmdb` do sistema baixada do MEGA, informar a `APP_KEY` original, validar o arquivo e restaurar os dados cadastrados. A confirmação exige a senha atual e a palavra `RESTAURAR`. O fluxo cria uma cópia local do banco anterior para reversão e usa um banco temporário para aplicar migrações de versões anteriores antes da troca.
- Cópias novas do banco usam compressão gzip explícita no formato PostgreSQL customizado antes da criptografia. O painel aceita arquivos de até 8 MB; os arquivos dos equipamentos são recuperados separadamente. Consulte `docs/DISASTER_RECOVERY.md`.
- O indicador de progresso do envio ao MEGA volta a 0% quando não há cópias de equipamentos pendentes. A contagem de cópias verificadas permanece visível.

## v2.6.106 · 17/12/2026

- A cópia dos dados do painel no MEGA deixa de ser diária. Após uma cópia inicial, o sistema gera outra quando mudam cadastros, credenciais, políticas ou configurações; edições próximas são agrupadas por cinco minutos. O histórico normal das execuções não dispara uma nova cópia. O botão manual continua disponível para solicitar uma cópia mesmo sem mudanças.
- A tela MEGA remove o horário diário sem apagar o valor antigo do banco. A migração adiciona assinaturas de conteúdo para reconhecer mudanças; uma instalação que já usa o MEGA recebe uma cópia de referência após a atualização. Backups de equipamentos continuam seguindo suas próprias políticas e envios.
- Novas cópias dos equipamentos são compactadas antes da criptografia (`.gz.bmenc`); as antigas (`.bmenc`) mantêm o formato anterior. O teste de ida e volta confirmou a recuperação do conteúdo original. A lista de resultados individuais foi retirada da aba MEGA; quando houver cópias com falha, um botão compacto permite reenviá-las sem expor a lista.

## v2.6.105 · 17/12/2026

- Adiciona a cópia criptografada dos backups de equipamentos e dos dados do sistema para o MEGA. A conta, a pasta, os tipos de cópia e o horário são configurados no painel. A conta permanece conectada após reiniciar o serviço. A funcionalidade começa desligada em instalações novas e existentes.
- A página mostra espaço usado e livre, o progresso da fila de equipamentos, histórico e ações de conexão. Os novos arquivos são organizados por pasta configurada, equipamento e data. Os caminhos de cópias anteriores permanecem válidos.
- A exclusão automática de cópias antigas do MEGA tem controle próprio e começa desligada, inclusive nas instalações que já usam a integração experimental. Ela não afeta os backups locais. A cópia verificada mais recente de cada equipamento e do sistema é protegida.
- A integração OneDrive permanece suspensa por padrão. Nenhum cliente é atualizado automaticamente ao publicar esta versão.

## v2.6.104 · 17/12/2026

- A integração OneDrive fica suspensa por padrão. O painel oculta sua configuração, bloqueia as ações exclusivas e não inicia envios manuais ou agendados nem renova a autorização Microsoft.
- **Instalações que ativaram o OneDrive deixam de realizar novos envios após a atualização.** Configurações, tokens e arquivos remotos existentes são preservados para eventual retomada. A recuperação local dos arquivos `.bmdb` existentes permanece disponível.
- Backups locais dos equipamentos, criptografia, `APP_KEY`, credenciais e demais tarefas continuam operando. A variável `BACKUP_ONEDRIVE_ENABLED` tem valor padrão `false`.
- Homologação isolada: PHPUnit completo (657 testes, 4.860 asserções), Pint, backup criptografado de PostgreSQL sintético restaurado com contagem e hash idênticos, ciclo do agendador, inspeção visual de Configurações e ensaio de atualização e rollback a partir da v2.6.103.

## v2.6.103 · 17/12/2026

- Em **Configurações → Backup do sistema no OneDrive**, o administrador pode conectar uma conta pessoal Microsoft, ativar a cópia diária do banco e solicitar um envio imediato. O banco é criptografado antes do upload; tokens e segredo da aplicação são guardados criptografados. O resultado aparece no painel e gera aviso pelo Telegram quando o canal está ativo. O modo Microsoft 365 está preparado para teste com conta corporativa.
- A cópia cobre os cadastros e demais registros do PostgreSQL. Os arquivos de backup dos equipamentos e a `APP_KEY` continuam exigindo guarda externa separada. A integração Microsoft ainda precisa de teste real com Hotmail e de restauração ponta a ponta antes de ser usada como única cópia externa.

## v2.6.102 · 16/12/2026

- A wiki Huawei OLT registra a configuração confirmada na MA5800-X7: autosave local de dados e configuração às 00:30 e envio FTP periódico da configuração às 01:00. O teste do caminho FTP já passou; o ciclo agendado continua pendente de observação. Somente documentação.

## v2.6.101 · 16/12/2026

- A wiki Huawei OLT registra o teste da MA5800-X7 V100R023C11 SPH205: após corrigir um espaço no usuário, o FTP recebeu o arquivo manual e um arquivo gerado por `auto-backup manual configuration`. A validação do artefato no painel e o disparo periódico às 01:00 continuam pendentes. Somente documentação; sem mudança no instalador ou na aplicação.

## v2.6.100 · 16/12/2026

- Instalações novas pelo `setup.sh` iniciam o FTP com quatro origens permitidas: `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16` e `100.64.0.0/10`. O instalador grava a mesma lista no painel e no firewall. `--resume` preserva a configuração existente; instalações já em uso não recebem novos CIDRs automaticamente.
- A wiki Huawei OLT registra o salvamento local às 00:30 e o envio FTP às 01:00 como **pendente de validação do primeiro ciclo automático**. O envio manual já funcionou; a chegada automática ainda precisa ser conferida após o horário na OLT e no painel.

## v2.6.99 · 16/12/2026

- No login SSH de equipamentos Huawei VRP de rede, o motor responde `N` somente ao aviso exato de troca da senha inicial e continua até o prompt normal. O teste da credencial e o backup compartilham esse tratamento. Equipamentos que não mostram o aviso seguem o fluxo anterior. A senha e a política de segurança do equipamento não são alteradas.

## v2.6.98 · 16/12/2026

- O guia de pós-instalação informa o usuário `backup_manager`, a senha aleatória exibida pelo instalador e como gerar outra no servidor antes de concluir o primeiro acesso. A documentação esclarece que não existe senha fixa compartilhada entre clientes. Não há mudança no código da aplicação ou no banco.

## v2.6.97 · 16/12/2026

- O clone padrão agora parte da release validada. Em uma instalação nova iniciada pela branch `main`, `setup.sh` consulta as tags publicadas e seleciona a versão estável mais recente antes de instalar; se a consulta falhar, interrompe a instalação. Uma tag escolhida explicitamente continua respeitada.
- A release reúne os históricos da antiga `main` e da v2.6.96 para que instalações na v2.6.77 possam atualizar pelo menu `upgrade.sh` sem desabilitar a verificação de ancestralidade. O código da aplicação permanece o mesmo da v2.6.96.

## v2.6.96 · 16/12/2026

- Ao recriar uma conta FTP de backup, o sistema reaproveita um vínculo antigo da mesma política, limpa a credencial FTP legada desse vínculo e evita erro 500 por associação duplicada. O histórico de backups e recibos é preservado.
- O teste do formulário de login com porta pública de proxy usa uma URL explícita, independente da URL fictícia do ambiente de testes. A verificação completa passou: 647 testes Laravel (4.808 asserções) e 156 testes do motor Python. A homologação passou em recuperação e saúde do motor.

## v2.6.95 · 16/12/2026

- Uma instalação nova cria as mesmas sete políticas ativas da homologação. O seeder ajusta **MikroTik SSH** para diário às 02:00, **ZTE OLT SSH** para diário às 01:30 e **FiberHome OLT** para diário às 01:00 com transferência FTP; as demais políticas já coincidiam. A retenção inicial continua em 30 dias. Instalações existentes e políticas personalizadas não são alteradas.
- O guia de instalação e as wikis operacionais foram atualizados com os nomes, métodos e horários atuais. Nenhum equipamento, vínculo ou credencial é copiado para uma nova instalação.

## v2.6.94 · 16/12/2026

- A explicação da análise MA5600 deixa claro que a ausência de `sysname` se refere ao arquivo FTP, não ao nome configurado na OLT. Na homologação, uma coleta SSH nova da MA5680T confirmou que o equipamento apresenta `sysname`, enquanto o arquivo FTP da execução 2347 não contém esse campo. A classificação **Reconhecido** permanece.

## v2.6.93 · 16/12/2026

- A configuração Huawei MA5600/MA5680T com estrutura reconhecida passa a mostrar **Reconhecido** mesmo quando não traz o campo opcional `sysname`. A explicação informa a ausência do nome do equipamento sem sugerir falha do backup. A verificação de integridade do artefato permanece independente.

## v2.6.92 · 16/12/2026

- Em **Configurações → Retenção de backups**, o botão **Ativar limpeza automática** permanece visível quando a rotina está desligada. Até gerar uma prévia recente, ele fica desabilitado e explica o passo necessário. Quando ligada, a tela oferece **Desativar limpeza automática**.
- Quatro uploads FTP temporários históricos passam a receber o aviso **Arquivo temporário de FTP** na análise. A página de execução identifica esses artefatos como incompletos e não oferece um link de download que retornaria 404. O receptor já bloqueia novos arquivos temporários com esse nome.

## v2.6.91 · 16/12/2026

- A análise da Huawei MA5600/MA5680T também reconhece o cabeçalho `[MA5600V...:]` usado no arquivo real da execução 2347. A v2.6.90 reconhecia apenas a variante `[!Software Version ...]`; por isso a execução continuava como **Não reconhecido**. O novo padrão foi conferido no arquivo existente sem exibir seu conteúdo.
- Em **Configurações → Retenção de backups**, os textos explicam os limites e a rotina diária com frases mais diretas. Os botões de prévia e desativação ficam lado a lado em telas largas, com rótulos claros; a ativação continua exigindo prévia e confirmação.

## v2.6.90 · 16/12/2026

- A análise de conteúdo FTP identifica a estrutura textual Huawei MA5600/MA5680T. Se faltar `sysname`, mostra **Aviso** e explica que a identificação do equipamento não apareceu no arquivo.
- Arquivos Huawei DBv2 (`.dat`) e ZIPs com estrutura válida recebem **Aviso** com o formato identificado e a informação de que o conteúdo interno não foi analisado. Isso evita que esses formatos sejam exibidos apenas como **Não reconhecido**. A verificação de tamanho e SHA-256 do artefato continua separada da análise de conteúdo.
- A página de execução exibe a explicação da análise. Um método de manutenção permite repetir a análise de artefatos FTP disponíveis e íntegros sem modificar os arquivos de backup.

## v2.6.89 · 16/12/2026

- A página de execução destaca equipamento, resultado, horários e arquivo do backup; o download fica junto do arquivo. Dados de identificação técnica ficam em uma seção expansível. As orientações FTP da página não presumem um fabricante.
- A auditoria identifica eventos internos sem IP como **Ação interna (sem IP)**; eventos de autenticação sem endereço mostram **Não informado**. Nenhum IP local é inventado.
- As políticas padrão passam a se chamar **FiberHome OLT** e **A10 Backup do Sistema**. A migration renomeia somente os nomes padrão existentes, preservando métodos, agendamentos, vínculos e nomes personalizados.

## v2.6.88 · 16/12/2026

- O bloco **Backups em atraso** do dashboard aparece somente quando há ao menos um equipamento com backup atrasado. Com zero atrasos, o bloco inteiro fica oculto. Não há alteração no cálculo dos atrasos nem migration.

## v2.6.87 · 16/12/2026

- As frases de ajuda dos campos **Nome do equipamento** e **Fabricante** foram removidas do formulário de equipamentos. A opção **Outro fabricante...** continua disponível na lista. Não há alteração de lógica nem migration.

## v2.6.86 · 16/12/2026

- A saúde dos equipamentos considera a data de mudança do agendamento ao avaliar backups antigos. Alterar uma política de semanal para diária não gera um alerta de atraso antes da primeira janela da nova programação. Edições só de nome não reiniciam essa contagem. A migration adiciona `schedule_changed_at`; os agendamentos existentes continuam como estão.
- Na edição de equipamento, a ajuda de **Intervalo esperado do FTP** não cita Huawei quando o equipamento é MikroTik ou de outro fabricante. Ela explica que o campo monitora o prazo de chegada e não agenda o envio.
- Na homologação, a política FiberHome OLT Telnet mudou de semanal para diária às 01h em 16/12, após a janela do dia. A data dessa mudança será registrada na nova coluna; a próxima execução está prevista para 17/12 às 01h no horário da instância.

## v2.6.85 · 16/12/2026

- A política **ZTE OLT SSH** explicita que a coleta SSH atende OLTs ZTE. O tipo OLT é fixado internamente ao criar ou editar essa política; o vínculo com equipamento ZTE de rede é recusado. A migration renomeia a política ZTE SSH existente e aplica a restrição sem alterar seu agendamento ou histórico.
- O dashboard lista até cinco equipamentos com backup atrasado, mostrando política, último backup válido e link para o histórico. A lista usa o mesmo diagnóstico por equipamento da página de saúde.
- Na página de saúde, **Alertas e atenção** fica alinhado ao lado de **Backups armazenados** em telas largas. A verificação da homologação continua apontando a olt-fiberhome por atraso de backup; os serviços e a fila estão saudáveis.

## v2.6.84 · 16/12/2026

- As ajudas da coleta SSH e do agendamento diário descrevem o que a política faz e evitam citar opções de agendamento que não estejam selecionadas. Não há alteração no agendamento nem migration.

## v2.6.83 · 16/12/2026

- O atalho **FTP** no menu Ações de um equipamento aparece somente quando ele pode usar o assistente e ainda não possui conta FTP atribuída. Depois que a conta é cadastrada, ativa ou inativa, o atalho e sua janela deixam de aparecer; a conta continua acessível na área de contas FTP. Não há migration.

## v2.6.82 · 16/12/2026

- Uma política SSH por fabricante atende os tipos de equipamento compatíveis. A política padrão **Huawei SSH** serve para OLTs e equipamentos de rede; o engine escolhe o driver pelo fabricante e tipo do equipamento vinculado. Tipo de equipamento, método e artefato deixam de aparecer na edição SSH; o texto explicativo não presume que seja uma OLT.
- A atualização migra os vínculos ativos e inativos da política Huawei de rede para a política Huawei SSH baseada na antiga política OLT. Os cinco equipamentos Huawei da homologação passam a usar o agendamento diário das 01h, conforme solicitado. Política e vínculos antigos ficam arquivados, com o histórico preservado. Vínculos com execuções em andamento ou conflito ficam para revisão.
- A lista de políticas mostra o nome completo, sem subtítulo de escopo e sem a coluna Método. O cadastro inicial continua distinguindo SSH, FTP e Telnet para gravar o protocolo correto.

## v2.6.81 · 16/12/2026

- As janelas de criar e editar política não fecham ao clicar fora. O usuário continua usando os botões para salvar, cancelar ou fechar.

## v2.6.80 · 16/12/2026

- A edição da FTP Geral mostra somente nome, retenção, observações e estado ativo. Fabricante, tipo de equipamento, método, artefato e forma de início são fixos nessa política e deixam de aparecer como campos editáveis. As ajudas de texto não citam fabricantes ou métodos de outras políticas.
- Políticas FTP novas são gerais. Políticas FTP antigas que ainda tenham escopo de fabricante ou tipo podem ser editadas sem perder esse escopo. Não há migration.

## v2.6.79 · 16/12/2026

- Uma política **FTP Geral**, sem limite de fabricante ou tipo, recebe arquivos enviados por equipamentos de qualquer fabricante. A conta FTP continua exclusiva por equipamento; IP do servidor, usuário, senha, caminho e frequência são configurados no próprio dispositivo. FiberHome OLT mantém o fluxo especial Telnet + FTP, e VSOL V1600GT continua sem backup FTP.
- Instalações novas recebem somente a FTP Geral como política FTP padrão. Na atualização, vínculos ativos de políticas FTP compatíveis migram para ela quando a retenção coincide. Vínculos antigos e políticas sem uso ficam arquivados, preservando execuções, observações e retenção do histórico. Políticas com retenção diferente, equipamentos incompatíveis ou execuções em andamento permanecem para revisão.
- O cadastro aceita outros fabricantes. O formulário de política explica o fluxo FTP sem misturar instruções específicas de Huawei, ZTE, MikroTik, Hillstone ou A10. As validações específicas de arquivos MikroTik e ZTE continuam ativas.

## v2.6.78 · 16/12/2026

- Os formulários de criação e edição de equipamentos e credenciais não enviam ao pressionar Enter em campos de texto. Suas janelas não fecham ao clicar fora; o salvamento e o cancelamento continuam disponíveis pelos botões.
- A janela de criação de conta FTP e a de troca de senha FTP seguem a mesma proteção contra fechamento por clique fora e envio por Enter nos campos.
- Mensagens padrão de validação, autenticação e redefinição de senha exibidas pelo painel foram traduzidas para português. O erro de IP inválido agora identifica o campo como **IP de gerenciamento**. Não há migration.
- A cópia de backup Huawei para o Telegram envia a configuração validada assim que ela chega, mesmo sem o arquivo de dados correspondente. Se os dois arquivos chegarem juntos, o envio segue agrupado. Não há migration.

## v2.6.77 · 14/12/2026

- Alertas individuais de backup no Telegram aguardam 24 horas após o cadastro de um equipamento enquanto ele ainda não tem o primeiro backup válido. Isso cobre falhas de teste durante a homologação e a ausência do primeiro recebimento FTP. Após o primeiro backup, falhas novas alertam normalmente; avisos do sistema e do servidor FTP não são adiados. O painel de saúde continua mostrando a situação real.

## v2.6.76 · 14/12/2026

- A auditoria identifica solicitações de inspeção e exclusão FTP como **Solicitado** e explica que cada linha é uma etapa imutável; a conclusão aparece em outra linha. Os registros originais continuam intactos. No ambiente de teste, as 46 linhas FTP com resultado técnico `pending` têm evento posterior para a mesma conta; não há exclusões em andamento nem erros de sincronização.

## v2.6.75 · 14/12/2026

- A inspeção física exigida na prévia de exclusão FTP permanece válida por cinco minutos, dando tempo para escolher o modo e digitar a frase de confirmação. A limpeza continua fazendo uma verificação física atual antes de remover arquivos. A conta `firmware` (#3) foi excluída com sucesso pelo operador após uma nova inspeção; esta atualização evita a expiração prematura observada na página.

## v2.6.74 · 14/12/2026

- Exclusões de contas FTP pendentes revogam o acesso usando o banco PureDB já publicado antes de consultar as senhas das demais contas. Uma falha na leitura de uma senha ativa não segura mais essa revogação. Contas desativadas também são retiradas do banco nessa etapa. O reconciliador continua verificando as demais contas nos ciclos seguintes.

## v2.6.73 · 14/12/2026

- O rodapé do menu do painel mostra a versão do código instalado, lida diretamente do arquivo `VERSION` do checkout. O contêiner web recebe esse arquivo em montagem somente de leitura. Não há alteração nas regras de backup ou FTP.

## v2.6.72 · 14/12/2026

- A prévia de exclusão FTP não mostra mais a seção de detalhes técnicos e caminhos. Após solicitar a exclusão, o aviso aparece dentro da lista de contas, sem sobrepor as demais linhas. O estado **Exclusão em andamento** continua visível na própria conta até a revogação terminar.

## v2.6.71 · 14/12/2026

- A prévia de exclusão da conta FTP passa a ser uma página própria, organizada como a exclusão de equipamentos. Mostra identificação da conta, resumo do impacto, três opções de alcance e confirmação ao final. A frase e o campo de confirmação só são ativados após escolher uma opção; detalhes técnicos ficam recolhidos. O fluxo de exclusão e suas proteções permanecem os mesmos.

## v2.6.70 · 14/12/2026

- A janela **Excluir conta FTP** mostra primeiro um resumo de recebimentos, arquivos e tamanho, seguido dos três modos de exclusão e da frase de confirmação. Os caminhos e estados técnicos ficam em uma seção expansível. A apresentação segue os padrões visuais da exclusão de equipamentos; as regras de exclusão não mudaram.

## v2.6.69 · 14/12/2026

- A conta FTP e o dashboard mostram o nome final legível do arquivo armazenado nos recebimentos FiberHome Telnet + FTP. O nome técnico `bm-exec-<id>.cfg` continua reservado à correlação do envio; o histórico e o artefato preservam seus dados originais.

## v2.6.68 · 14/12/2026

- O backup FiberHome por Telnet + FTP agora registra o recebimento na conta FTP junto com a conclusão do artefato. Assim, **Último recebimento**, o histórico da conta, os relatórios e o diagnóstico mostram o arquivo enviado pela OLT. O aviso de senha alterada nessa conta orienta a executar um novo backup; a senha FTP é usada automaticamente pelo sistema.
- O recebimento da execução real #2292 foi vinculado à conta `olt-fiberhome` no ambiente de teste. A conta mostra `bm-exec-2292.cfg` como armazenado; o artefato #1052 permanece íntegro.

## v2.6.67 · 14/12/2026

- A política única **FiberHome OLT Telnet** permite escolher **Ler configuração pelo terminal** ou **Disparar envio FTP pela OLT**. No segundo modo, o motor acessa a OLT por Telnet, executa `upload ftp config` e só conclui após receber e validar o arquivo em uma conta FTP de backup vinculada à OLT. Senhas não entram na fila nem nos logs.
- O modo Telnet + FTP foi homologado por backup manual na FiberHome V104R002: execução #2292 concluída, artefato #1052 de 90.338 bytes com integridade válida. A instalação atual usa esse modo; o agendamento automático ainda não foi testado. A migration adiciona a opção à política e mantém o modo terminal como padrão nas demais instalações.

## v2.6.66 · 14/12/2026

- A OLT FiberHome V104R002 passa a ter coleta de configuração salva por Telnet (`show startup-config`), teste de credencial e política padrão. A migração adiciona a política em instalações existentes sem alterar vínculos atuais; instalações novas recebem a política pelo seeder.
- Arquivos FTP em quarentena por falta de política só são reprocessados após pedido na conta FTP. O painel volta a mostrar **Reprocessar arquivos**. Arquivos recebidos antes de ativar a cópia no Telegram não são enviados como backups novos; um arquivo histórico processado depois é identificado pela data original.
- Guias de equipamentos e pendências FiberHome foram atualizados. A atualização de clientes existentes continua manual pelo `upgrade.sh` ou por tag; a instalação nova pode selecionar `v2.6.66` antes de executar o instalador.

## v2.6.65 · 14/12/2026

- O modal **Política de backup** de roteadores e switches Huawei de rede mostra o atalho **Criar conta FTP** quando ainda não há conta ativa, como já ocorre em OLT ZTE. O formulário FTP abre com o equipamento selecionado. Não há migration.

## v2.6.64 · 14/12/2026

- O quadro **Recebimentos FTP recentes** do dashboard também oculta os dois `.txt` auxiliares rejeitados da OLT ZTE. O filtro ocorre antes do limite de cinco itens, permitindo que os backups recebidos ocupem a lista. Outras rejeições e os registros de quarentena permanecem disponíveis. Não há migration.

## v2.6.63 · 14/12/2026

- A tela da conta FTP de OLT ZTE oculta os arquivos auxiliares `cfg_patchCfgForOam.txt` e `cfg_patchcfgforoam.txt` quando rejeitados por extensão. Os recibos permanecem em quarentena para auditoria; outros arquivos rejeitados continuam visíveis. Os backups `.dat`, `.sav` e `.cfg` não mudam. Não há migration.

## v2.6.62 · 12/12/2026

- A política padrão **A10 Backup Completo** passa a ser criada **Ativa** no catálogo mesmo quando a integração A10 está desligada, como solicitado. Uma migration ativa a política padrão existente somente quando não há vínculos, preservando políticas personalizadas e decisões operacionais de equipamentos já vinculados. Ativar a política não habilita a integração: criar ou ativar vínculo A10 e executar backup continuam exigindo `BACKUP_A10_ENABLED=true`. Há uma migration de dados.

## v2.6.61 · 12/12/2026

- A política padrão A10 passa a se chamar **A10 Backup Completo**, sem modelo no título. Uma migration renomeia somente a política padrão anterior **A10 TH1040**; nomes personalizados, vínculos e estado ativo permanecem. O catálogo de novas instalações usa o nome genérico. A política continua limitada ao fabricante A10 Networks e a equipamentos de rede; o driver segue homologado apenas para o fluxo testado no TH1040 com ACOS 4.1.4-GR1-P14. Há uma migration de dados.

## v2.6.60 · 12/12/2026

- Na lista e no formulário de Políticas, o escopo técnico `network` passa a ser descrito como **equipamentos de rede, incluindo firewalls**. Isso corrige o rótulo “Roteadores e switches” mostrado para a política A10, cujo equipamento do lab é Firewall / CGNAT, sem alterar a compatibilidade das políticas. A wiki A10 esclarece que o TH1040 foi homologado com ACOS 4.1.4-GR1-P14 e que outro modelo, como o 3030S, exige validação antes de usar o backup. Não há migration.

## v2.6.59 · 12/12/2026

- A política **A10 TH1040** passa a constar do catálogo padrão mesmo sem equipamento A10 cadastrado. Em instalações novas, o seeder a cria; nas existentes, uma migration a adiciona somente se não houver política A10, preservando políticas e vínculos atuais. Ela fica inativa quando a integração A10 está desligada, sem habilitar transferência nem associar equipamentos. Quando a integração já está habilitada, a nova política pode nascer ativa. Há uma migration de dados.

## v2.6.58 · 12/12/2026

- A wiki de equipamentos inclui o procedimento completo do Hillstone SG-6000-E5760P com StoneOS 5.5: preparação no painel, política e conta FTP, origem permitida, comandos de exportação manual e auto-backup, validação e diagnóstico. O envio automático real foi confirmado e armazenado às 17:15 no fuso do painel. O guia explica que o padrão sem `interval` verifica mudanças a cada hora e só envia quando a configuração mudou. Atualização apenas de documentação; não há migration.

## v2.6.57 · 12/12/2026

- A revisão dos fluxos de horário do painel corrigiu dois pontos nos ZIPs de backup: o nome do ZIP ZTE agora usa o fuso configurado na instância, e os arquivos manuais Huawei são agrupados pela data local, inclusive quando o recebimento cruza a meia-noite UTC. Os horários armazenados em UTC e as datas das integrações API permanecem como antes. Não há migration.

## v2.6.56 · 12/12/2026

- A lista **Todos FTP** mostra “Último recebimento” no fuso configurado no painel, como já fazia o detalhe da conta. O vencimento dos tokens de integração também usa esse fuso nas duas telas em que aparece. A tela de criação de conta FTP carrega o fabricante para que o gerador de senha reconheça Hillstone. Os horários armazenados no banco não mudam. Não há migration.

## v2.6.55 · 12/12/2026

- Para contas FTP de backup Hillstone, a criação e a rotação de senha aceitam apenas letras e números, conforme a restrição observada no comando de auto-backup do StoneOS. O botão **Gerar** produz 24 caracteres compatíveis e a tela explica o requisito. Contas de outros fabricantes mantêm as regras atuais; contas Hillstone existentes precisam ter a senha rotacionada se ela contiver símbolos. Não há migration.

## v2.6.54 · 12/12/2026

- A atualização cria a política ativa **Hillstone FTP** com retenção de 30 dias quando há equipamentos Hillstone de rede já cadastrados sem vínculo FTP e a associa a eles. Vínculos FTP existentes, inclusive desativados, são preservados. Novas instalações recebem a política no catálogo inicial. A conta FTP do equipamento ainda deve ser criada e configurada pelo operador. Uma migration adiciona a política e os vínculos necessários.

## v2.6.53 · 12/12/2026

- O teste de credencial SSH do Hillstone de rede agora verifica conexão, autenticação e chave do servidor sem executar comandos no equipamento. Esse teste é independente do backup por FTP Push e não comprova recebimento de arquivo. Não há migration.

## v2.6.52 · 12/12/2026

- Equipamentos Hillstone de rede podem receber backups de configuração por FTP Push com conta e política próprias. O catálogo inclui o SG-6000-E5760P; o artefato recebido é armazenado como `.cfg` e mantém o nome original. O painel orienta a criação da conta e informa que o StoneOS envia somente após mudança de configuração. A recepção foi verificada por teste sintético; o envio do equipamento do cliente ainda precisa ser validado em campo. Não há migration.

## v2.6.51 · 12/12/2026

- O detalhe de falhas de backup na Auditoria mostra “Código de erro” e a explicação em português dos códigos conhecidos, como “Tempo limite SSH excedido. (SSH_TIMEOUT)”. O código original permanece visível para suporte. Não há migration.

## v2.6.50 · 12/12/2026

- Na lista e nos detalhes da Auditoria, o resultado de análise de conteúdo sem formato reconhecido aparece como “Formato não reconhecido”. Os campos do detalhe usam “Situação” e “Mensagem”. O código técnico permanece disponível para diagnóstico; o backup armazenado não é alterado. Não há migration.

## v2.6.49 · 12/12/2026

- A exclusão completa de conta FTP remove também os registros de cópia no Telegram vinculados aos artefatos apagados, sem tocar nos de outros equipamentos. A auditoria de exclusão de equipamento agora identifica o equipamento por nome e ID, além do usuário, IP disponível e quantidades removidas. O detalhe da análise de conteúdo explica em português os formatos não reconhecidos, sem confundi-los com falha no backup. Não há migration.

## v2.6.48 · 12/12/2026

- O item agrupado na lista de Artefatos agora se chama apenas “Backup ZTE”. Os nomes dos arquivos permanecem nos detalhes e dentro do ZIP. Não há migration.

## v2.6.47 · 12/12/2026

- Na página Artefatos, o trio completo `startrun.dat`, `startrun.sav` e `patch.cfg` de um mesmo envio FTP ZTE aparece em uma linha “Backup ZTE (3 arquivos)”, com tamanho total e botão para baixar o ZIP. A paginação conta o trio como um item; os arquivos originais continuam preservados. Envios ZTE de arquivo único seguem em uma linha. Não há migration.

## v2.6.46 · 12/12/2026

- O download de backups FTP de OLTs ZTE entrega um ZIP identificado pelo nome da OLT, independentemente do modelo: o trio completo entra no mesmo ZIP; um envio com apenas um arquivo entra em um ZIP de um arquivo. ZIPs já enviados pela OLT permanecem como estão. Os botões de artefatos ZTE FTP indicam “Baixar ZIP”. Os arquivos originais continuam armazenados individualmente. Não há migration.

## v2.6.45 · 12/12/2026

- O diagnóstico geral não fica mais “Desconhecido” apenas porque o processador de backups está ocioso. A linha do processador continua “Ocioso”, enquanto falhas e outros estados desconhecidos continuam aparecendo no resumo. Não há migration.

## v2.6.44 · 12/12/2026

- Na conta FTP de uma OLT ZTE C3xx, arquivos extras rejeitados entre `startrun.dat`, `startrun.sav` e `patch.cfg` não dividem mais o trio em grupos separados. Os arquivos rejeitados continuam visíveis em quarentena. Para extensões não aceitas, a tela informa quais extensões de backup ZTE são permitidas. Não há migration.

## v2.6.43 · 12/12/2026

- A lista de envios FTP de OLTs ZTE C600/C610/C650/Titan trata cada arquivo recebido como um envio e mostra o estado real de armazenamento. Um arquivo armazenado aparece como “1 arquivo · Armazenado”, sem aviso incorreto de conjunto incompleto. A apresentação dos trios da linha C3xx permanece agrupada. Não há migration.

## v2.6.42 · 12/12/2026

- A wiki ZTE C650/Titan documenta o ajuste `clock timezone BRT -3` confirmado na OLT, a conferência da hora com uma referência confiável e a relação entre o relógio local e o horário do backup automático. O índice da wiki identifica a linha Titan. Atualização apenas de documentação; não há migration.

## v2.6.41 · 12/12/2026

- A página da conta FTP de uma OLT ZTE agrupa os três arquivos de cada envio em um item recolhido, com horário, resultado e tamanho total. Ao abrir o item, os arquivos e seus destinos ou motivos continuam visíveis. Contas de outros fabricantes mantêm a lista atual. Não há migration.

## v2.6.40 · 12/12/2026

- Quando uma política FTP válida passa a estar vinculada ao equipamento, o motor procura automaticamente os arquivos daquela conta retidos apenas por falta de política e tenta processá-los. Não é necessário clicar em “Reprocessar arquivos”. Arquivos sem identificação física única permanecem em quarentena. Não há migration.

## v2.6.39 · 12/12/2026

- O motor agora aceita os comandos internos que buscam e confirmam pedidos de reprocessamento FTP; pedidos já registrados na v2.6.38 continuam disponíveis. O diagnóstico registra a causa quando a varredura FTP falha. O painel esclarece que “Crítico” significa ausência de backup FTP válido, mesmo quando arquivos foram recebidos e rejeitados. Não há migration.

## v2.6.38 · 12/12/2026

- A conta FTP mostra em português o motivo dos arquivos rejeitados. Após vincular uma política FTP, o operador pode solicitar o reprocessamento dos arquivos dessa conta retidos por falta de política; o motor só recupera arquivos cuja identificação física seja única. Uma migration adiciona o registro do pedido de reprocessamento aos recebimentos FTP.

## v2.6.37 · 12/12/2026

- O diagnóstico `engine:health` agora mostra os nomes e estados em português. Quando não há backup em execução, exibe “Processador de backups · Ocioso — Nenhum backup está em execução. Isso é normal.” A saída JSON conserva os códigos usados por integrações. Não há migration.

## v2.6.36 · 12/12/2026

- A descrição da API de integração não menciona uma aplicação específica. Ao criar um token, o administrador pode escolher **Sem expiração**; tokens com prazo e tokens existentes conservam a validade configurada, e todos continuam revogáveis. A área de Configurações não repete mais os atalhos de Administração já presentes no menu. Uma migration torna a data de expiração opcional.

## v2.6.35 · 12/12/2026

- Os avisos das políticas FTP e SSH identificam o fabricante e o tipo de equipamento, incluindo o envio automático pela OLT ZTE e os fluxos distintos da Huawei FTP. Na lista, os nomes deixam de repetir FTP ou SSH quando a coluna Método já informa o transporte; os nomes cadastrados continuam intactos. Os rótulos de abrangência foram esclarecidos. Não há migration.

## v2.6.34 · 11/12/2026

- A criação de políticas mostra explicações curtas para os campos, inclusive exemplos dos limites de retenção em dias e quantidade e do vínculo posterior com o equipamento. Não há migration.

## v2.6.33 · 11/12/2026

- Políticas SSH podem agendar o backup a cada 15 dias. O operador escolhe a primeira data no calendário e o horário local; o intervalo continua atravessando os meses sem mudar. A retenção por dias ou quantidade já existente permanece configurável na política e precisa ser ativada em Configurações → Retenção de backups após conferir a prévia. Uma migration adiciona a data inicial opcional às políticas sem modificar os agendamentos atuais nem os backups existentes.

## v2.6.32 · 11/12/2026

- A Auditoria mostra `ASnúmero · nome da organização` quando a base GeoIP ASN identifica o IP. O guia explica como instalar as bases Country e ASN em uma instalação já concluída para exibir país, bandeira e organização. Não há migration.

## v2.6.31 · 11/12/2026

- A lista de Credenciais ganhou “Buscar nesta página”, com filtro imediato por credencial, equipamento, IP, tipo, usuário, porta e status. A busca atua somente nas linhas da página atual da lista paginada. Não há migration.

## v2.6.30 · 11/12/2026

- O atualizador reinicia aplicativo, agendador e motor após trocar o código, inclusive no retorno automático, para que processos persistentes carreguem a versão instalada. A OLT-BADRA concluiu o backup SSH após reiniciar o motor; o artefato passou na verificação de tamanho e SHA-256. Não há migration.

## v2.6.29 · 11/12/2026

- O menu `upgrade.sh` aceita o número da opção ou a tag exibida, por exemplo `1` ou `v2.6.29`. O pedido de entrada mostra ambos os formatos. Não há migration.

## v2.6.28 · 11/12/2026

- A página de credenciais não exibe mais o aviso de que todos os equipamentos já possuem credencial. O seletor de nova credencial continua mostrando apenas equipamentos sem credencial. Não há migration.

## v2.6.27 · 11/12/2026

- O diagnóstico de saúde do motor informa alertas ao fim da atualização sem desfazer a troca de versão quando o aplicativo, banco, esquema e armazenamento já passaram na checagem de recuperação. Isso evita retorno indevido por indicadores históricos ou agendador momentaneamente atrasado. Não há migration.

## v2.6.26 · 11/12/2026

- O atualizador instala as dependências sem executar scripts Laravel no contêiner temporário e faz a descoberta de pacotes depois que o aplicativo e o PostgreSQL estão na rede do Compose. Também preserva a leitura dos arquivos de código durante a troca de versão e no retorno automático. Não há migration.

## v2.6.25 · 11/12/2026

- A coleta SSH de OLT ZTE avança automaticamente quando `show running-config` para à espera de espaço, mesmo se `terminal length 0` estiver ativo e nenhum marcador de paginação aparecer. O backup só é aceito após o retorno do prompt da OLT. Não há migration.

## v2.6.24 · 11/12/2026

- Ao associar uma política de backup pela janela do equipamento, a janela reabre após salvar e mostra o vínculo e a ação de testar o backup SSH. Não há migration.

## v2.6.23 · 11/12/2026

- As sugestões de OLT ZTE ficam limitadas aos modelos ZXA10 C300, C320, C350, C600, C610 e C650 documentados pela Multilaser PRO. A C600 aparece pelo nome completo **ZXA10 C600**. O campo continua aceitando digitação livre e modelos já cadastrados permanecem disponíveis. Não há migration.

## v2.6.22 · 11/12/2026

- `upgrade.sh` mostra as releases disponíveis em um menu SSH e executa a pré-verificação e a atualização após a escolha. Consulta as tags públicas do código, sem token nos servidores de clientes.
- O canal `--latest` consulta o manifesto sem autenticação; exige que `backup-manager-updates` seja público. O procedimento inicial por tag e os cuidados com os dados estão documentados. Não há migration.

## v2.6.21 · 11/12/2026

- O repositório privado `backup-manager-updates` indica a release disponível; `update.sh --latest` confere a tag e o commit antes do backup e da atualização interativa. Instalações com acesso ao canal precisam de um token de leitura local. O procedimento por tag continua disponível.
- No cadastro de credenciais, equipamentos que já têm credencial deixam de aparecer nas opções; a edição conserva o equipamento vinculado. A listagem de credenciais mostra o IP de gerenciamento e o teste SSH informa o endereço e a porta da falha.
- O painel usa “Sem backup” para equipamentos sem execução, e alterações nas origens FTP solicitam aplicação imediata ao firewall. O instalador retoma corretamente a configuração de FTP adiada. Não há migration nesta release.

## v2.6.20 · 08/12/2026

- A página da conta FTP mostra recebimentos e totais em MB a partir de 1 MiB, KB a partir de 1 KiB e bytes abaixo disso. As prévias de exclusão da conta FTP e de artefatos seguem a mesma regra. Não há migration.

## v2.6.19 · 08/12/2026

- As páginas de andamento de backup e integração FTP MikroTik detectam sessão expirada nas consultas automáticas e voltam ao login. O aviso de sessão compartilhado continua cobrindo todas as páginas internas. Não há migration.

## v2.6.18 · 08/12/2026

- O aviso de expiração da sessão aparece acima das janelas da página de equipamentos. Ao voltar à aba ou interagir após a expiração, a página leva ao login mesmo quando o navegador havia suspendido os temporizadores. O assistente FTP também volta ao login se a consulta de estado receber sessão expirada. Não há migration.

## v2.6.17 · 08/12/2026

- OLTs ZTE enviam seus três arquivos como um ZIP. Na Huawei, configuração (`.txt`, `.cfg` ou `.zip`) e dados (`.dat`) do mesmo envio formam um ZIP com nome do equipamento, tanto no painel quanto no Telegram. Arquivos temporários do Pure-FTPd não viram backups; tamanhos acima de 1 MiB são exibidos em MB.
- O FTP aceita arquivos abaixo de 1 GiB e processa backups grandes em partes. Um arquivo que pare exatamente no limite é rejeitado por possível truncamento. A interface de sessão volta a verificar o prazo ao recuperar foco.
- O `composer.lock` atualiza Laravel, Symfony e dependências relacionadas. A auditoria Composer passou de 31 alertas para zero; 591 testes PHP passaram com as novas versões. Não há migration nesta release.

## v2.6.16 · 05/12/2026

- As políticas podem definir fabricante e tipo de equipamento. Ao vincular, o painel mostra apenas opções compatíveis, e o servidor rejeita vínculos incompatíveis. A política Huawei de rede passou a se chamar **Huawei Roteadores e Switches SSH**; **Huawei OLT SSH** permanece separada. Novas instalações recebem essas políticas já classificadas. A coleta SSH real da OLT-huawei-base/MA5800-X15 concluiu com artefato íntegro após a aprovação da chave do host.

## v2.6.15 · 05/12/2026

- A coleta SSH na Huawei MA5800-X17 OLT-huawei-IPE foi validada em duas execuções manuais, com artefatos íntegros. A primeira tentativa falhou com `ARTIFACT_INVALID` sem causa detalhada; o driver agora registra apenas motivo de rejeição e tamanho da resposta, sem gravar a configuração em logs. A linha MA56xx continua aguardando teste real.

## v2.6.14 · 05/12/2026

- OLTs Huawei podem usar a política manual **Huawei OLT SSH** para coletar `display current-configuration` após `undo interactive`, `undo smart`, `scroll` e, quando necessário, `enable`. O motor exige chave SSH confiada, saída completa e sem paginação. MA5800 e MA56xx usam a mesma política, mas a coleta ainda requer teste real por linha antes de agendar.

## v2.6.13 · 05/12/2026

- A janela de política do equipamento oferece **Testar backup SSH** e acompanha a execução. A coleta ZTE lê respostas grandes sem reprocessar todo o texto a cada pacote e aceita o retorno ao prompt mesmo quando a OLT não inclui `end`. O teste real da OLT-VARAN/C650 concluiu com artefato íntegro.

## v2.6.12 · 05/12/2026

- Uma política **ZTE SSH** pode ser usada por OLTs ZTE de qualquer modelo. O motor coleta `show running-config` após `terminal length 0` e rejeita saída paginada ou incompleta. A política inicial é manual, sem associação automática; a execução real ainda precisa ser homologada antes do agendamento.

## v2.6.11 · 05/12/2026

- O modal FTP da lista de equipamentos mostra o equipamento, a situação da conta e o resumo das etapas antes de abrir o assistente.

## v2.6.10 · 05/12/2026

- O assistente de integração FTP do equipamento usa uma navegação lateral por etapas em telas largas, conteúdo mais legível e disposição adaptada para celular. O cartão de acesso ganhou um ícone coerente e ação mais clara.

## v2.6.9 · 05/12/2026

- O catálogo Huawei amplia NE40E, NetEngine 8000/8000E e switches de campus/data center conforme as páginas brasileiras da Huawei. NE20E permanece disponível em Linhas anteriores; a linha AR fica fora do escopo.

## v2.6.8 · 05/12/2026

- A revisão dos 13 fabricantes ampliou as sugestões de roteadores Huawei (NE8000/8000E, NE40E e NE20E), Juniper MX, Cisco ASR 9000 e MikroTik. O catálogo continua organizado por tipo e permite digitar um modelo ausente.

## v2.6.7 · 05/12/2026

- O botão **Entrar** foi centralizado no cartão de login, com tamanho proporcional ao texto.

## v2.6.6 · 05/12/2026

- A legenda abaixo da animação foi removida e o cabeçalho passou a mostrar “Central de backups”.

## v2.6.5 · 05/12/2026

- O selo da demonstração na página principal mostra “Online”; a legenda continua identificando os dados como simulados.

## v2.6.4 · 05/12/2026

- A página principal explica as notificações de backup sem citar o canal de envio. A prévia alterna automaticamente entre backups, notificações e organização com dados simulados.
- O login não mostra mais “Lembrar-me” e apresenta mais recursos na lateral, inclusive em telas pequenas.

## v2.6.3 · 05/12/2026

- A página principal usa “Equipamentos e POPs” e explica o termo ponto de presença no card de inventário.

## v2.6.2 · 05/12/2026

- O botão **Entrar** ficou mais compacto; os ícones do login e da API na página principal representam melhor suas funções.

## v2.6.1 · 05/12/2026

- O login recebeu um layout próprio alinhado à página principal, mantendo o mesmo formulário e a autenticação existente.
- A página principal usa os ícones SVG do sistema e textos mais claros para o fluxo e o acesso ao painel.

## v2.6.0 · 05/12/2026

- A página principal pública apresenta o fluxo e os recursos do Backup Manager, com acesso ao login. Usuários conectados continuam indo direto ao dashboard.
- O login ganhou um link de volta à página principal e texto alinhado ao acompanhamento dos backups.

## v2.5.13 · 05/12/2026

- As seções de Configurações e Notificações iniciam recolhidas. O bloco correspondente abre ao receber erros; a prévia de retenção permanece visível após ser gerada.

## v2.5.12 · 05/12/2026

- A lista de artefatos mostra arquivos disponíveis; o relatório existente mantém os removidos com data e motivo.
- Configurações e Notificações receberam melhorias de leitura. A cópia de backups no Telegram e as permissões do operador iniciam recolhidas.

## v2.5.11 · 05/12/2026

- A contagem de artefatos deixou de aparecer duas vezes na paginação.

## v2.5.10 · 05/12/2026

- O botão **Ver** leva ao painel de detalhes do artefato selecionado.

## v2.5.9 · 05/12/2026

- Fechar a edição de uma política aberta pela lista retorna à lista de políticas.

## v2.5.8 · 05/12/2026

- Políticas SSH e FTP exigem artefato de configuração; o fluxo A10 completo exige binário.
- O nome da política FTP da ZTE deixou de controlar a compatibilidade técnica.

## v2.5.5–v2.5.7 · 05/12/2026

- O formulário de políticas passou a começar vazio e a ocultar o método A10 na criação.
- O catálogo de modelos foi ampliado e revisado por fabricante, tipo e ciclo de vida.

## Versões anteriores

Consulte o [histórico detalhado](docs/RELEASE_CHECKLIST.md) e as [tags anteriores](https://github.com/TrevizamNetwork001/backup-manager-v2-/tags).
