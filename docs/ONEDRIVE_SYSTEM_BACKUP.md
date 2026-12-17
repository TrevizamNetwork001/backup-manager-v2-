# Backup do sistema no OneDrive

## Estado: suspenso

A integração OneDrive está desativada por padrão por `BACKUP_ONEDRIVE_ENABLED=false`.
O painel não mostra a configuração, as rotas respondem 404 e o agendador não
registra o envio. Mesmo uma instalação antiga com `enabled=true` no banco não
faz envios nem renova tokens enquanto a flag estiver desligada. O comando
`system:backup-run --force` também não envia. A suspensão não remove código,
configurações, tokens criptografados ou arquivos já enviados.

Os backups locais continuam independentes. O comando `system:backup-decrypt`
continua disponível para recuperar arquivos `.bmdb` existentes com a `APP_KEY`
original da instância. Não altere nem descarte essa chave por causa da suspensão.

### Retomada futura

1. Revisar a decisão de produto, as permissões Microsoft e os requisitos de
   segurança. A autorização com conta real ainda não foi homologada.
2. Verificar, antes de reativar, se há instalações com `enabled=true` e token
   preservado: elas poderão retomar o agendamento assim que a flag for ligada.
3. Homologar OAuth, envio, renovação, restauração e atualização em ambiente
   isolado. Se necessário, desconectar ou reconfigurar autorizações antigas.
4. Somente após aprovação e publicação, definir
   `BACKUP_ONEDRIVE_ENABLED=true` na configuração da aplicação e reiniciar os
   processos com a configuração Laravel atualizada.

As instruções abaixo são históricas e não estão disponíveis no painel enquanto
a função estiver suspensa.

Esta função copia **o banco de dados do Backup Manager**: POPs, equipamentos,
políticas, vínculos, contas FTP, credenciais criptografadas, usuários,
configurações e histórico registrado no banco. Não copia os arquivos de backup
dos equipamentos, a `APP_KEY`, certificados nem os arquivos `.env`. Para uma
recuperação completa, siga também [Recuperação da instância](DISASTER_RECOVERY.md).

## Criar a integração Microsoft

1. No [Microsoft Entra admin center](https://entra.microsoft.com/), registre
   uma aplicação chamada, por exemplo, `Backup Manager - Cliente`. Escolha
   contas pessoais Microsoft para Hotmail/Outlook ou contas da organização
   para Microsoft 365. A aplicação precisa aceitar **código de autorização
   para Web**; não escolha o tipo SPA.
2. Adicione uma URI de redirecionamento Web igual a
   `https://SEU-PAINEL/settings/system-backup/callback`. Use o domínio e a
   porta reais do painel. O endereço deve ser HTTPS e coincidir exatamente.
3. Crie um segredo de cliente na aplicação e copie o **valor** exibido uma vez.
   Guarde-o em local seguro. Não use a senha do Hotmail nesse campo.
4. Em permissões delegadas do Microsoft Graph, conceda
   `Files.ReadWrite.AppFolder` para conta pessoal. Para Microsoft 365 use
   `Files.ReadWrite`, pois a permissão AppFolder delegada pode não estar
   disponível para contas corporativas. O fluxo também pede `offline_access`
   para renovar a autorização.
5. No Backup Manager, abra **Configurações → Backup do sistema no OneDrive**,
   escolha o tipo de conta, informe o ID da aplicação, o segredo e o horário.
   Salve com o agendamento desativado. Clique **Conectar OneDrive** e faça login
   apenas na página da Microsoft. De volta ao painel, ative a cópia diária,
   salve e clique **Enviar cópia agora**. Verifique o resultado no painel e
   o arquivo na pasta `Apps/<nome da aplicação>` do OneDrive.

O Backup Manager armazena o segredo da aplicação e o token de renovação
criptografados com a `APP_KEY`. Ele não recebe nem armazena a senha da conta
Microsoft. O token é renovado quando necessário; se a autorização for revogada
ou o segredo expirar, a cópia falha e o painel mostra o erro. Reconecte a conta
após corrigir a aplicação. A opção Microsoft 365 está preparada, mas ainda
precisa de homologação com uma conta corporativa real.

## Agendamento, segurança e espaço

O agendador verifica o horário a cada minuto no fuso configurado da instância.
Um envio solicitado manualmente é iniciado pelo agendador em até um minuto.
Cada cópia usa um nome único `backup-manager-db-<data UTC>.bmdb`. O arquivo
PostgreSQL é criptografado em fluxo com XChaCha20-Poly1305 antes de sair da VM.
O arquivo temporário em texto puro é apagado ao terminar; o envio falha se o
dump não for gerado ou se o OneDrive não confirmar o tamanho final. O botão
**Desconectar** remove a autorização desta instância e desliga a agenda, sem
apagar arquivos já enviados.

O sistema não apaga cópias antigas automaticamente nesta primeira versão.
Confira periodicamente o espaço livre do OneDrive e mantenha uma retenção
externa adequada. Quando as notificações Telegram estão ativas, o resultado
do envio gera uma mensagem de sucesso ou falha, sem anexar o banco.

## Restaurar

1. Obtenha o arquivo `.bmdb` do OneDrive e a **APP_KEY exata** daquela
   instância, guardada separadamente. Prepare a mesma versão do Backup Manager
   ou uma versão compatível para restaurar o banco.
2. No contêiner `app`, descriptografe para um caminho privado que ainda não
   exista. O comando recusa sobrescrever arquivos:

   ```bash
   docker compose exec -T app php artisan system:backup-decrypt /caminho/copia.bmdb /caminho/copia.dump
   ```

3. Verifique o dump com `pg_restore --list`, siga o procedimento de restauração
   do PostgreSQL em [Recuperação da instância](DISASTER_RECOVERY.md), e apague o
   dump descriptografado após a recuperação. Restaure também os arquivos dos
   equipamentos e a configuração essencial. Valide com
   `php artisan system:recovery-check`.

**Limite desta entrega:** a integração Microsoft e a restauração ainda precisam
ser testadas ponta a ponta com uma conta real antes de depender desta cópia como
único plano de recuperação. O script local `scripts/system-backup.sh` continua
disponível como procedimento independente.
