# Backup da OLT Huawei

Os nomes de equipamentos usados nos testes abaixo, como `OLT-EXEMPLO-HUAWEI-A` e `OLT-EXEMPLO-HUAWEI-B`, são fictícios. Modelos, resultados e IDs das execuções descrevem os ensaios realizados.

Este guia é para a plataforma **Huawei / OLT**. Roteadores, switches e BNG com VRP usam [outro procedimento](WIKI_HUAWEI_VRP.md). Na MA5800, SSH Pull coleta texto e FTP Push envia um ZIP; escolha a política correspondente. A linha MA56xx ainda precisa de validação do backup completo no firmware real.

## Coleta de configuração por SSH

A política **Huawei OLT SSH** usa `ssh_pull/config` e começa como **manual**, sem associar automaticamente nenhuma OLT. Cadastre uma credencial SSH ativa, confirme a chave do host pelo fluxo de segurança SSH e associe a política ao equipamento. Em **Equipamentos → Ações → Política de backup**, use **Testar backup SSH** somente na OLT escolhida. Confira a execução concluída e a integridade do artefato antes de configurar agenda.

O motor executa `undo interactive`, `undo smart` e `scroll` na sessão, entra em `enable` se recebeu prompt `>`, e coleta `display current-configuration` em modo privilegiado. Não entra em `config` e não altera a configuração persistente da OLT. `scroll` remove as pausas por página. Se aparecer um pedido de senha adicional para `enable`, o teste falha; não coloque a senha na política nem na documentação.

Essa política é independente do modelo. A sintaxe de `scroll` existe na linha MA56xx, mas isso não confirma que a saída de `display current-configuration` de cada firmware dessa linha foi homologada. Faça um teste manual e verifique o arquivo antes de agendar. O artefato SSH é textual; o arquivo ZIP de backup via FTP permanece um fluxo separado.

### Evidência e limite do SSH

**Teste de campo em 05/12/2026:** a MA5800-X17 OLT-EXEMPLO-HUAWEI-B concluiu as execuções manuais SSH #2007 e #2008. Os artefatos #914 e #915 passaram na verificação de tamanho e SHA-256. A execução inicial #2006 falhou com `ARTIFACT_INVALID`, sem artefato e sem motivo específico registrado; por isso, acompanhe novas coletas antes de agendar. Esse teste não homologa a linha MA56xx.

Na MA5800-X15 OLT-EXEMPLO-HUAWEI-A, a primeira tentativa SSH #2009 ficou bloqueada pela chave do host ainda não aprovada. Depois da conferência e aprovação pelo operador, a execução #2010 concluiu e o artefato #916 (1.227.629 bytes) passou na verificação de tamanho e SHA-256. Esse teste também não homologa a linha MA56xx.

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
