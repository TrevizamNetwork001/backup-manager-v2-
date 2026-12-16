# Backup da OLT Huawei

Este guia não publica nomes, endereços, credenciais nem IDs dos equipamentos usados nos testes.

Este guia cobre a linha **Huawei MA5800 / OLT**. Roteadores, switches e BNG com VRP usam [outro procedimento](WIKI_HUAWEI_VRP.md). A MA5680T tem um [guia próprio](WIKI_HUAWEI_MA5680T.md); outros modelos e firmwares MA56xx precisam de teste próprio. Na MA5800, SSH Pull coleta texto e FTP Push envia um ZIP; escolha a política correspondente.

## Coleta de configuração por SSH

A política **Huawei SSH** usa `ssh_pull/config` para OLTs e equipamentos de rede Huawei. Em instalação nova, ela vem com agenda diária às **01:00**, mas sem equipamentos associados. Cadastre uma credencial SSH ativa, confirme a chave do host pelo fluxo de segurança SSH e associe a política ao equipamento. Em **Equipamentos → Ações → Política de backup**, use **Testar backup SSH** na OLT escolhida. Confira a execução concluída e a integridade do artefato antes de depender da agenda.

O motor executa `undo interactive`, `undo smart` e `scroll` na sessão, entra em `enable` se recebeu prompt `>`, e coleta `display current-configuration` em modo privilegiado. Não entra em `config` e não altera a configuração persistente da OLT. `scroll` remove as pausas por página. Se aparecer um pedido de senha adicional para `enable`, o teste falha; não coloque a senha na política nem na documentação.

Essa política pode ser compartilhada entre OLTs e equipamentos de rede Huawei, mas cada modelo e firmware precisa de validação própria. Faça um teste manual e verifique o arquivo antes de depender da agenda. O artefato SSH é textual; o arquivo ZIP de backup via FTP permanece um fluxo separado.

### Evidência e limite do SSH

**MA5800-X17, 05/12/2026:** duas coletas manuais SSH concluíram e os artefatos passaram na verificação de tamanho e SHA-256. Uma tentativa inicial falhou com `ARTIFACT_INVALID`, sem arquivo; acompanhe novas coletas antes de agendar. Esse teste da MA5800 não homologa outras linhas.

**MA5800-X15:** a primeira tentativa SSH ficou bloqueada pela chave do host ainda não aprovada. Depois da conferência e aprovação pelo operador, a coleta concluiu e o artefato passou na verificação de tamanho e SHA-256. Esse teste da MA5800 não homologa outros modelos.

## Envio de configuração por FTP

**Referência de campo:** MA5800-X15, MA5800V100R021C11 SPH306. O envio manual da configuração em ZIP foi validado. Os comandos podem variar por firmware; confira a ajuda `?` da própria OLT.

### Preparar no Backup Manager

1. Cadastre `OLT-EXEMPLO` como **Huawei / OLT**, ativa e no POP correto. Substitua o nome e o POP pelos dados reais.
2. Crie uma conta FTP **Backup** vinculada a ela e aguarde o provisionamento. Confirme associação ativa à política **FTP Geral** (`ftp_push/config/manual`).
3. Consulte host, usuário e senha em **Contas FTP**. O destino `203.0.113.10` abaixo é ilustrativo; use o host exibido no painel. O FTP usa TCP 21 e portas passivas TCP 30000–30009. Libere o IP de origem visto após NAT em **Configurações → Origens permitidas no FTP**.

### Configurar na OLT

#### Procedimento em validação: salvamento 00:30 e envio FTP 01:00

Em 16/12/2026, uma OLT Huawei foi configurada para salvar a configuração local diariamente às **00:30** e enviar o arquivo de configuração ao FTP às **01:00**, conforme o relógio da OLT (`display time` mostrou fuso `-03:00`). O envio manual ao mesmo servidor funcionou após liberar a origem no firewall. **O primeiro envio automático às 01:00 ainda não foi observado; este procedimento permanece pendente de validação.**

```text
autosave time 00:30:00
autosave time on
display autosave configuration
file-server auto-backup configuration primary 203.0.113.10 ftp user
display file-server auto-backup configuration
auto-backup period configuration disable
auto-backup period configuration interval 1 time 01:00
display auto-backup period configuration config
auto-backup period configuration enable
display auto-backup period configuration config
save
```

O servidor FTP e a conta devem vir do painel; `203.0.113.10` é apenas exemplo. Na OLT observada, o servidor primário já estava configurado, por isso não foi necessário cadastrá-lo novamente. A sintaxe do horário é `hh:mm`; `02:00:00` foi rejeitado. Uma tentativa de usar `02:00` recebeu aviso de intervalo inferior a 30 minutos entre tipos de backup; `01:00` foi aceito após conferir os horários configurados. Verifique também `display auto-backup period data config`, `alarm-event` e `log` antes de alterar horários. Não interprete a aceitação de `enable` como prova de que o novo horário foi salvo: confira o `display` depois de cada mudança.

Para concluir a validação, após **01:00 no relógio da OLT**, confirme em **Contas FTP → Recebimentos recentes** um arquivo novo dessa conta, a execução **FTP recebido / Concluído** e a integridade do artefato. Compare nome e horário com o teste manual. Se não chegar, confira a origem vista após NAT, as portas FTP, a conta e os registros da OLT. O backup de dados (`data`) é um agendamento separado e não foi incluído neste procedimento.

#### MA5800-X7 V100R023C11 SPH205: teste do caminho de auto-backup

Em outra OLT, a consulta inicial mostrou **nenhum servidor de auto-backup**, envio periódico da configuração **desativado** com horário já gravado em **01:00**, e autosave local com `data` como tipo em operação. Foi configurado um servidor FTP primário e habilitado o envio periódico da configuração com intervalo 1, mantendo o horário 01:00.

Depois do teste FTP, o operador trocou o autosave local por um horário fixo: `autosave type all`, `autosave interval off`, `autosave time 00:30:00` e `autosave time on`. O `display autosave configuration` confirmou os intervalos de `data` e `configuration file` desligados, ambos os horários ligados às **00:30**, o intervalo de configuração modificada de 120 minutos desligado e o tipo em operação **data and configuration file**. O `display auto-backup period configuration config` continuou mostrando envio periódico **enable**, intervalo 1, às **01:00**. O operador informou ter executado `save`. Assim, os horários configurados estão separados por 30 minutos; o primeiro ciclo completo ainda precisa ser observado.

O primeiro teste manual falhou porque o usuário FTP foi digitado com um espaço no final; o log do servidor registrou a recusa desse nome. Após corrigir o usuário em `ftp set`, `backup configuration ftp` concluiu na OLT, e o servidor registrou login bem-sucedido e upload do arquivo de teste. A credencial de `file-server auto-backup configuration` foi corrigida separadamente. Após `save` terminar, `auto-backup manual configuration` gerou login bem-sucedido e upload de um arquivo `CONFIGURATION_...txt` de 68.196 bytes no log do FTP. Uma tentativa desse comando durante `save` havia sido recusada por conflito de operação. Não repita os comandos enquanto a OLT estiver salvando ou transferindo arquivos.

Esses logs confirmam **autenticação e entrega dos arquivos ao receptor FTP** nos dois caminhos. Ainda é preciso conferir no painel o recebimento, a execução e a integridade do artefato dessa OLT. O disparo **sem intervenção às 01:00** também continua pendente de observação. Os horários do log do servidor e do relógio da OLT podem estar em fusos diferentes; compare o instante após converter o fuso.

O teste manual e o auto-backup usam destinos configurados separadamente. `ftp set` prepara o envio manual; `file-server auto-backup configuration` prepara o agendado. A CLI observada solicitou usuário e senha em prompts após a escolha de `ftp user`; confirme a sintaxe com `?` antes de digitar a credencial.

```text
ftp set
file-server auto-backup configuration primary 203.0.113.10 ftp user
auto-backup period configuration interval 1 time 05:00
auto-backup period configuration enable
display file-server auto-backup configuration
display auto-backup period configuration config
save
```

`05:00` é um **exemplo**; ajuste ao horário desejado e ao relógio da OLT. O campo de agendamento no Backup Manager permanece **manual** para FTP Push, pois quem envia é a OLT. Configuração de `data` é separada e não faz parte da política de configuração aqui descrita. Não coloque senha em exemplos, tickets ou capturas.

### Testar sem aguardar o horário

Para validar o destino manual configurado por `ftp set`, use um nome novo e verifique a confirmação na CLI:

```text
backup configuration ftp 203.0.113.10 teste-config
```

Se a versão suportar, teste também **o destino do auto-backup** por `auto-backup manual configuration`. Confira a sintaxe com `auto-backup manual ?`; esse disparo é diferente do `backup configuration ftp` acima. Uma execução de teste aberta no painel que exige `bm-exec-<ID>.cfg` só termina com o nome exato indicado naquela tentativa.

### Conferir sucesso

Em **Contas FTP → conta → Recebimentos recentes**, confirme um arquivo novo `Armazenado`. Depois confira a execução **FTP recebido / Concluído** e o artefato disponível. A MA5800 real enviou ZIP de configuração com armazenamento e integridade válidos; isso não prova, por si só, o próximo horário periódico. Para homologar a agenda, observe outro arquivo no horário configurado.

Se houver erro de usuário, senha ou servidor, confira a senha atual da conta no painel e atualize **ambas** as configurações da OLT: `ftp set` e `file-server auto-backup configuration`. Veja a cronologia e as variantes de CLI em [Huawei OLT por FTP Push](HUAWEI_OLT_FTP.md).
