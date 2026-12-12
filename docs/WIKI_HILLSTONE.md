# Wiki: backup do Hillstone SG-6000 por FTP

**Modelo validado em campo:** SG-6000-E5760P com StoneOS 5.5R10P2. O equipamento envia a configuração ao Backup Manager por **FTP Push**. O envio manual e um envio automático após mudança de configuração foram recebidos e armazenados em 12/12/2026. Confira a ajuda `?` se a sintaxe diferir em outro firmware.

Os endereços e nomes nos comandos são fictícios: `203.0.113.10` representa o servidor FTP, `CGNAT-EXEMPLO` o equipamento no painel e `cgnat-exemplo` sua conta FTP. Use os valores da sua instalação. Não registre senhas nem a saída completa de `show configuration auto-backup` na wiki ou em chamados; a saída contém a senha codificada.

## 1. Preparar a integração no painel

1. Em **Equipamentos**, cadastre o Hillstone como equipamento de **rede**, ativo, com fabricante **Hillstone**, modelo e POP corretos. O IP de gerenciamento serve para a credencial e o teste SSH opcional; o FTP é iniciado pelo próprio firewall.
2. Em **Políticas de backup**, confirme a política ativa **Hillstone FTP**: método `ftp_push`, artefato `config`, agenda **manual**, escopo Hillstone/rede e retenção inicial de 30 dias. Se ela não existir, crie uma política com esses dados; ajuste a retenção conforme o contrato do cliente. Associe a política ao equipamento em **Equipamentos → Política de backup**. “Manual” aqui significa que o Backup Manager não agenda o envio FTP; o StoneOS decide quando enviar.
3. Em **Todos FTP**, crie uma conta de finalidade **Backup** exclusiva para o equipamento. Aguarde a conta mostrar **Ativa** e **Pronto para receber: SIM**. Em **Mostrar acesso FTP**, consulte destino, usuário e senha atuais. A senha do auto-backup Hillstone deve conter **apenas letras e números**; o botão **Gerar** da conta Hillstone produz uma senha compatível. Após rotacionar a senha, atualize também a configuração no firewall.
4. Em **Configurações → Origens permitidas no FTP**, autorize o IP de origem que o servidor realmente vê após NAT e aguarde **Aplicada no firewall**. A conexão usa TCP 21 e as portas passivas TCP 30000–30009. O IP de gerenciamento cadastrado pode ser diferente do IP de saída do FTP. Veja [Controle de origem do FTP](FTP_ACCESS_CONTROL.md).

O campo **Intervalo esperado do FTP (horas)** no cadastro do equipamento monitora a ausência de recebimentos. Ele não configura o relógio do StoneOS. Como esta família só envia quando a configuração muda, deixe esse campo vazio se não houver um prazo operacional de recebimento esperado; silêncio sem mudança não comprova falha.

## 2. Configurar o auto-backup no StoneOS

No modo de configuração, substitua os marcadores pelos dados da conta FTP. `path /` usa a raiz isolada dessa conta no Backup Manager.

```text
SG-6000# configure
SG-6000(config)# configuration auto-backup ftp 203.0.113.10 user cgnat-exemplo password <SENHA_FTP> path /
SG-6000(config)# save
SG-6000(config)# show configuration auto-backup
```

Responda às confirmações do `save` conforme a CLI solicitar. Confira no `show` o destino, o usuário e `path /`; **oculte o campo `password` inteiro antes de compartilhar a saída**, mesmo quando estiver codificado. Se houver opção `interval`, ela recebe horas. Sem `interval` explícito, o padrão documentado do StoneOS 5.5 é verificar a configuração **a cada 1 hora** e enviar o arquivo **somente quando detectar uma mudança**. O último upload não define uma hora fixa para o próximo. Uma alteração salva pode ser enviada na próxima verificação, sem transmissão imediata ao executar `save`; executar `save` novamente sem mudança não obriga um novo arquivo. Várias mudanças antes da mesma verificação podem resultar em um único envio. [Guia CLI da Hillstone, seção “Backing up Configuration File Automatically”](https://kb.hillstonenet.com/en/wp-content/uploads/2017/11/StoneOS_CLI_User_Guide_Complete_Book_5.5R5-1.pdf#page=392).

## 3. Testar o transporte sem esperar o automático

No modo privilegiado, faça uma exportação manual com **nome novo**. A sintaxe abaixo foi aceita no equipamento validado; confirme os parâmetros com `?` antes de executar em outra versão.

```text
SG-6000# export configuration startup to ftp server 203.0.113.10 user cgnat-exemplo password <SENHA_FTP> teste-hillstone.cfg
```

`Export ok` confirma a exportação pela CLI. Abra **Todos FTP → conta → Recebimentos recentes** e confirme que `teste-hillstone.cfg` está **Armazenado**. Confira também a execução concluída e o artefato disponível e íntegro. O sucesso manual valida aquele envio e as credenciais usadas nele; a configuração de auto-backup deve ser conferida separadamente.

## 4. Confirmar o automático

Depois de uma **mudança real salva** na configuração do firewall, acompanhe a próxima verificação do StoneOS e procure um **novo** recebimento na mesma conta. O StoneOS 5.5R10P2 observado enviou um arquivo com nome iniciado por `config.root.`; os testes manuais usaram `hillstone-startup.cfg`. No caso validado, o envio automático apareceu às **17:15:27 no fuso do painel**, com **13,8 KB** e status **Armazenado**. Os testes manuais anteriores haviam chegado às 15:50 e 16:04. A diferença entre um horário do log do servidor FTP e o painel pode ser apenas o fuso; compare o mesmo evento antes de concluir que houve dois backups.

Em **Execuções de backup**, confira a nova execução de origem FTP concluída. Em **Artefatos**, confira disponibilidade, tamanho e integridade do `.cfg` armazenado. Um login no FTP e uma mensagem de upload mostram que a transferência ocorreu, mas o status **Armazenado** no painel confirma que o Backup Manager processou o arquivo.

## 5. Diagnosticar ausência de recebimento

1. Confirme que houve **mudança salva** depois de configurar o auto-backup e que passou tempo suficiente para a próxima verificação. Sem mudança, a ausência de arquivo é esperada. Confira `show configuration auto-backup` sem divulgar o campo da senha.
2. Verifique a conta no painel: **Ativa**, **Pronto para receber: SIM**, política vinculada e origem FTP aplicada. Se a senha foi rotacionada, atualize a credencial no StoneOS.
3. No firewall, consulte `show logging event` e `show logging configuration` para identificar tentativas e o momento da alteração salva. Esses comandos são de leitura. [Guia de logs da Hillstone](https://kb.hillstonenet.com/en/wp-content/uploads/2017/01/StoneOS_CLI_User_Guide_Monitor_5.5R4.pdf#page=85).
4. No servidor do Backup Manager, consulte as tentativas de login e upload da conta:

   ```bash
   docker compose logs --since 3h ftp | grep -i 'cgnat-exemplo'
   ```

   Use o usuário real no filtro. Falha de autenticação indica conferir a senha e o provisionamento da conta. Login com upload, mas sem recebimento **Armazenado**, indica conferir **Recebimentos recentes**, quarentena e a execução correspondente. Sem tentativa visível no FTP, volte ao auto-backup no StoneOS e à rota, NAT e origens permitidas. Evite publicar logs completos que exponham dados do cliente.

## SSH é uma verificação separada

O botão **Testar conexão SSH** da credencial Hillstone verifica acesso e chave do servidor; ele não executa nem agenda esse backup. Um timeout SSH na porta configurada não impede o envio FTP pelo StoneOS. O envio FTP automático acima foi confirmado independentemente do teste SSH.

[Voltar à wiki de equipamentos](WIKI_EQUIPAMENTOS.md).
