# Backup da OLT Huawei MA5680T

**Versão validada:** MA5600V800R018C10, patch SPH102. Os endereços e nomes abaixo são exemplos; use os dados do painel e não publique credenciais ou saídas de configuração da OLT.

## SSH Pull: configuração textual

Cadastre a OLT como **Huawei / OLT**, com credencial SSH ativa e chave de host aprovada. Associe a política compartilhada **Huawei SSH** (`ssh_pull/config`) ao equipamento e use **Testar backup SSH**. Em instalação nova, a agenda dessa política é diária às 01:00. A política pode ser a mesma usada por uma MA5800; cada OLT possui sua própria associação e credencial.

O motor executa `undo interactive`, `undo smart` e `scroll`, seguido de `display current-configuration`. Duas coletas manuais nessa versão concluíram e geraram artefatos textuais com tamanho e SHA-256 válidos, mesmo hash e sem marcadores de paginação. Uma tentativa anterior retornou `SSH_AUTH_FAILED` enquanto havia outra sessão SSH aberta; após seu encerramento, as duas coletas concluíram. Isso sugere possível limite de sessões, mas não confirma a causa do erro. A agenda SSH não foi ativada e a restauração não foi testada.

## FTP Push: envio manual da configuração

1. Crie uma conta FTP de finalidade **Backup** exclusiva para a OLT e confirme **Pronto para receber**. Associe a política **FTP Geral** (`ftp_push/config/manual`) ao equipamento; confira se conta, política e associação estão ativas.
2. Em **Configurações → Origens permitidas no FTP**, cadastre o IPv4 de origem que o servidor vê **depois do NAT** e aguarde **Aplicada no firewall**. O IP de gerenciamento da OLT e o destino FTP podem ser diferentes dessa origem.
3. Na OLT, configure o usuário e a senha mostrados na conta FTP do painel. Nesta release, `ftp set` pede os dados em prompts, sem parâmetros na linha:

   ```text
   MA5680T(config)# ftp set
   User Name(<=40 chars): <USUARIO_DA_CONTA>
   User Password(<=40 chars): <DIGITE_A_SENHA_SEM_EXIBIR>
   ```

4. Com a configuração que deseja copiar já salva, envie um teste manual. `203.0.113.10` representa o **destino FTP** de exemplo; substitua pelo host exibido no painel:

   ```text
   MA5680T(config)# backup configuration ftp 203.0.113.10 teste-olt.txt
   Are you sure to continue? (y/n)[n]: y
   ```

   Aguarde a mensagem final `Backing up files is successful from the host to the maintenance terminal`. A mensagem `Backing up files starts` e o retorno ao prompt, sozinhos, ainda não confirmam o envio.

5. No painel, confira **novo recebimento Armazenado**, execução `FTP recebido / Concluída` e artefato com verificação de tamanho e SHA-256 válida. Os testes manuais desta versão produziram o mesmo conteúdo com nomes sem extensão, `.txt` e `.zip`. O nome `.txt` foi armazenado internamente como `.cfg`; o nome `.zip` continha **texto puro, não ZIP compactado**. Prefira `.txt` para o teste manual e não use `.zip` sem validar um formato compactado real.

As primeiras tentativas não chegaram ao receptor porque a origem ainda não estava cadastrada na ACL FTP. Depois da aplicação da regra, o envio manual funcionou. O backup `data` é um fluxo diferente e não foi testado nesta homologação.

## Agendamento automático: configurado, primeiro ciclo pendente

Há também um [procedimento de campo com salvamento às 00:30 e envio FTP às 01:00](WIKI_HUAWEI_OLT.md#procedimento-em-validação-salvamento-0030-e-envio-ftp-0100), ainda pendente de confirmação do primeiro envio automático. O agendamento de 06:00 descrito abaixo pertence à homologação anterior desta MA5680T; não substitua um pelo outro sem conferir o equipamento e seu relógio.

O envio manual e o auto-backup usam configurações de credencial separadas. Na versão validada, a ajuda da CLI confirmou `file-server auto-backup configuration primary <IP> ftp user`; esse comando pede usuário e senha em prompts. A conta FTP da OLT tem raiz isolada, então deixe `Path` vazio. Após configurar o servidor, confirme com `display file-server auto-backup configuration` que o primário usa FTP e a conta correta, ocultando IP e usuário antes de compartilhar a saída.

O agendamento foi salvo com intervalo **1 dia**, hora **06:00** e estado **enable**:

```text
file-server auto-backup configuration primary 203.0.113.10 ftp user
auto-backup period configuration interval 1 time 06:00
display auto-backup period configuration config
auto-backup period configuration enable
display auto-backup period configuration config
save
```

`203.0.113.10` é um endereço reservado para documentação; use o destino mostrado no painel. Só habilite depois que o comando de horário for aceito e os dois `display` mostrarem servidor e horário corretos. Nesta OLT, a tentativa de mudar a configuração para 05:00 foi rejeitada por conflito de 30 minutos com o horário de `debug trace`, mesmo estando desativado. O `enable` executado após uma tentativa rejeitada ativou o horário antigo de 01:00; o operador desativou esse estado antes de configurar 06:00. Os outros tipos de auto-backup tinham horários de 00:00 a 05:00. Não altere o `autosave` local da OLT para resolver esse conflito; ele é diferente do envio FTP.

Confirme a data, a hora e o fuso com `display time`. O primeiro ciclo diário ainda precisa ser observado: após 06:00 **no relógio da OLT**, procure um novo recebimento dessa conta, execução `ftp_received` concluída e artefato íntegro. Compare com o último envio manual para não confundir os testes. O nome e o formato do arquivo automático ainda não foram confirmados; examine o conteúdo antes de tratá-lo como ZIP ou como arquivo apto para restauração.
