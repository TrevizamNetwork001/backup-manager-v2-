# Backup da OLT Huawei

Este guia não publica nomes, endereços, credenciais nem IDs dos equipamentos usados nos testes.

Este guia é para a plataforma **Huawei / OLT**. Roteadores, switches e BNG com VRP usam [outro procedimento](WIKI_HUAWEI_VRP.md). Na MA5800, SSH Pull coleta texto e FTP Push envia um ZIP; escolha a política correspondente. Na MA5680T, a coleta SSH foi validada na versão indicada abaixo; outros modelos e firmwares MA56xx precisam de teste próprio.

## Coleta de configuração por SSH

A política **Huawei OLT SSH** usa `ssh_pull/config` e começa como **manual**, sem associar automaticamente nenhuma OLT. Cadastre uma credencial SSH ativa, confirme a chave do host pelo fluxo de segurança SSH e associe a política ao equipamento. Em **Equipamentos → Ações → Política de backup**, use **Testar backup SSH** somente na OLT escolhida. Confira a execução concluída e a integridade do artefato antes de configurar agenda.

O motor executa `undo interactive`, `undo smart` e `scroll` na sessão, entra em `enable` se recebeu prompt `>`, e coleta `display current-configuration` em modo privilegiado. Não entra em `config` e não altera a configuração persistente da OLT. `scroll` remove as pausas por página. Se aparecer um pedido de senha adicional para `enable`, o teste falha; não coloque a senha na política nem na documentação.

Essa política é compartilhada entre OLTs Huawei, mas cada modelo e firmware precisa de validação própria. Faça um teste manual e verifique o arquivo antes de agendar. O artefato SSH é textual; o arquivo ZIP de backup via FTP permanece um fluxo separado.

### Evidência e limite do SSH

**MA5800-X17, 05/12/2026:** duas coletas manuais SSH concluíram e os artefatos passaram na verificação de tamanho e SHA-256. Uma tentativa inicial falhou com `ARTIFACT_INVALID`, sem arquivo; acompanhe novas coletas antes de agendar. Esse teste da MA5800 não homologa outras linhas.

**MA5800-X15:** a primeira tentativa SSH ficou bloqueada pela chave do host ainda não aprovada. Depois da conferência e aprovação pelo operador, a coleta concluiu e o artefato passou na verificação de tamanho e SHA-256. Esse teste da MA5800 não homologa outros modelos.

**MA5680T, MA5600V800R018C10 com patch SPH102, 14/12/2026:** duas coletas manuais pela política **Huawei OLT SSH** concluíram. Os dois artefatos passaram na verificação física de tamanho e SHA-256, apresentaram o mesmo hash, continham seções de configuração e não tinham marcadores de paginação. Uma tentativa anterior retornou `SSH_AUTH_FAILED` enquanto havia uma sessão SSH manual aberta; após o encerramento dessa sessão, as duas coletas funcionaram. Isso sugere um possível limite de sessões, sem confirmar a causa do erro. A validação cobre a coleta SSH de configuração nessa versão; agendamento e restauração não foram testados. Os nomes, endereços e credenciais do equipamento não são publicados aqui.

## Envio de configuração por FTP

**Referência de campo:** MA5800-X15, MA5800V100R021C11 SPH306. O envio manual da configuração em ZIP foi validado. Os comandos podem variar por firmware; confira a ajuda `?` da própria OLT.

### Preparar no Backup Manager

1. Cadastre `OLT-EXEMPLO` como **Huawei / OLT**, ativa e no POP correto. Substitua o nome e o POP pelos dados reais.
2. Crie uma conta FTP **Backup** vinculada a ela e aguarde o provisionamento. Confirme associação ativa à política Huawei FTP (`ftp_push/config/manual`).
3. Consulte host, usuário e senha em **Contas FTP**. O destino `203.0.113.10` abaixo é ilustrativo; use o host exibido no painel. O FTP usa TCP 21 e portas passivas TCP 30000–30009. Libere o IP de origem visto após NAT em **Configurações → Origens permitidas no FTP**.

### Configurar na OLT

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
backup configuration ftp 203.0.113.10 teste-config.zip format zip
```

Se a versão suportar, teste também **o destino do auto-backup** por `auto-backup manual configuration`. Confira a sintaxe com `auto-backup manual ?`; esse disparo é diferente do `backup configuration ftp` acima. Uma execução de teste aberta no painel que exige `bm-exec-<ID>.cfg` só termina com o nome exato indicado naquela tentativa.

### Conferir sucesso

Em **Contas FTP → conta → Recebimentos recentes**, confirme um arquivo novo `Armazenado`. Depois confira a execução **FTP recebido / Concluído** e o artefato disponível. A MA5800 real enviou ZIP de configuração com armazenamento e integridade válidos; isso não prova, por si só, o próximo horário periódico. Para homologar a agenda, observe outro arquivo no horário configurado.

Se houver erro de usuário, senha ou servidor, confira a senha atual da conta no painel e atualize **ambas** as configurações da OLT: `ftp set` e `file-server auto-backup configuration`. Veja a cronologia e as variantes de CLI em [Huawei OLT por FTP Push](HUAWEI_OLT_FTP.md).
