# FiberHome AN5116-06 — backup por Telnet ou Telnet + FTP

Este procedimento foi validado em uma OLT FiberHome com software **V104R002**. Outras versões precisam de teste próprio. O método do Backup Manager é **Coleta via Telnet** (`telnet_pull/config`); a credencial é Telnet, com a porta configurada para a OLT.

## Configuração no Backup Manager

1. Cadastre a OLT como **FiberHome / OLT** e informe o modelo e o IP de gerenciamento.
2. Em **Credenciais**, cadastre a conta Telnet e use **Testar conexão TELNET**. O teste confirma login e acesso ao prompt privilegiado `Admin#` após `enable`.
3. Associe a política **FiberHome OLT** à OLT e selecione essa credencial. Em instalação nova, ela vem com agendamento diário às **01:00** e com **Disparar envio FTP pela OLT**. Crie a conta FTP de backup e confirme o destino e a ACL antes de depender da agenda. Para usar **Ler configuração pelo terminal**, altere a transferência na mesma política.
4. Em **Equipamentos → Política de backup**, clique **Testar backup Telnet**. Confirme execução **Concluída**, artefato `.cfg` disponível e integridade válida.

Na opção **Ler configuração pelo terminal**, o driver entra em `Admin#`, passa por `cd service`, executa `terminal length 0`, volta com `cd ..` e lê `show startup-config`. Esta saída representa a **configuração salva**. Na versão validada, `show running-config` sem argumentos retorna comando incompleto; a ajuda exige slot e PON. O autosave observado estava habilitado a cada 1440 minutos. Para verificar na sua OLT:

```text
Admin# show auto_save
Admin# show startup-config
```

Telnet transmite credenciais e configuração sem criptografia. Restrinja o acesso à rede de gerência e prefira SSH quando houver suporte validado para este firmware. Não use a política SSH de outros fabricantes com uma credencial Telnet FiberHome.

## Opção Telnet + FTP

Na **mesma política**, mantenha **Disparar envio FTP pela OLT** ou selecione essa opção se a política tiver sido alterada. Crie antes uma conta FTP de finalidade **Backup**, vinculada exclusivamente à FiberHome, e aguarde o provisionamento. Configure no painel o IPv4 de destino FTP alcançável pela OLT e libere na ACL o IPv4 de origem observado após NAT. A senha dessa conta deve conter apenas letras e números.

O motor entra na OLT por Telnet e executa `upload ftp config` com um nome exclusivo da execução. A execução só fica **Concluída** após o arquivo chegar à conta certa, estabilizar, ser armazenado e passar pela validação de conteúdo e integridade. Se o arquivo não chegar no prazo, a execução falha. O agendamento, quando ativado na política, ocorre no Backup Manager.

O caminho Telnet + FTP foi homologado na OLT V104R002. O Backup Manager iniciou a execução manual **#2292**, enviou o comando pela sessão Telnet, recebeu o arquivo pela conta FTP de backup da OLT e criou o artefato **#1052** (`.cfg`, 90.338 bytes). `ArtifactStorage::verify()` confirmou tamanho e SHA-256 (`valid`). A política do ambiente de teste ficou selecionada em **Disparar envio FTP pela OLT**. O agendamento automático ainda não foi exercitado; teste o horário escolhido antes de depender dele operacionalmente.

## Envio FTP manual como teste separado

A mesma OLT aceita `upload FTP config <IP_FTP> <USUARIO> <SENHA> <ARQUIVO>`. O `upload` envia **da OLT para o servidor**; `load` faz o caminho inverso. Use, por exemplo, um IP reservado para documentação:

```text
Admin# upload FTP config 192.0.2.10 <USUARIO_FTP> <SENHA_FTP> backup-teste.cfg
```

Em laboratório, um envio FTP manual foi recebido e armazenado após corrigir o NAT de saída da OLT. A conta usada era do tipo **Servidor de arquivos**, para testar o transporte. Esse recebimento genérico não cria execução nem artefato de backup vinculado à OLT. A opção Telnet + FTP exige uma conta de **Backup** vinculada à OLT.

Na homologação, os comandos de configuração presentes no arquivo FTP e no artefato Telnet coincidiram; a diferença de tamanho decorreu da formatação e das quebras de linha da CLI.

Se o FTP mostrar `Failed` e o servidor não registrar conexão, confira no roteador de saída se a OLT recebe um IPv4 público após NAT e se há retorno na TCP 21. Depois confira as portas passivas do servidor e a ACL para o IPv4 de origem observado. Não cole comandos com senha em tickets ou páginas.
