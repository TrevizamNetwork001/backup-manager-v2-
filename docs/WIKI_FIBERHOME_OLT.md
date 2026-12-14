# FiberHome AN5116-06 — backup por Telnet

Este procedimento foi validado em uma OLT FiberHome com software **V104R002**. Outras versões precisam de teste próprio. O método do Backup Manager é **Coleta via Telnet** (`telnet_pull/config`); a credencial é Telnet, com a porta configurada para a OLT.

## Configuração no Backup Manager

1. Cadastre a OLT como **FiberHome / OLT** e informe o modelo e o IP de gerenciamento.
2. Em **Credenciais**, cadastre a conta Telnet e use **Testar conexão TELNET**. O teste confirma login e acesso ao prompt privilegiado `Admin#` após `enable`.
3. Associe a política **FiberHome OLT Telnet** à OLT e selecione essa credencial. A política padrão começa como **Manual**.
4. Em **Equipamentos → Política de backup**, clique **Testar backup Telnet**. Confirme execução **Concluída**, artefato `.cfg` disponível e integridade válida.

O driver entra em `Admin#`, passa por `cd service`, executa `terminal length 0`, volta com `cd ..` e lê `show startup-config`. Esta saída representa a **configuração salva**. Na versão validada, `show running-config` sem argumentos retorna comando incompleto; a ajuda exige slot e PON. O autosave observado estava habilitado a cada 1440 minutos. Para verificar na sua OLT:

```text
Admin# show auto_save
Admin# show startup-config
```

Telnet transmite credenciais e configuração sem criptografia. Restrinja o acesso à rede de gerência e prefira SSH quando houver suporte validado para este firmware. Não use a política SSH de outros fabricantes com uma credencial Telnet FiberHome.

## Envio FTP manual como teste separado

A mesma OLT aceita `upload FTP config <IP_FTP> <USUARIO> <SENHA> <ARQUIVO>`. O `upload` envia **da OLT para o servidor**; `load` faz o caminho inverso. Use, por exemplo, um IP reservado para documentação:

```text
Admin# upload FTP config 192.0.2.10 <USUARIO_FTP> <SENHA_FTP> backup-teste.cfg
```

Em laboratório, um envio FTP manual foi recebido e armazenado após corrigir o NAT de saída da OLT. A conta usada era do tipo **Servidor de arquivos**, para testar o transporte. Esse recebimento genérico não cria execução nem artefato de backup vinculado à OLT. Para o backup integrado desta homologação, use a política Telnet acima.

Na homologação, os comandos de configuração presentes no arquivo FTP e no artefato Telnet coincidiram; a diferença de tamanho decorreu da formatação e das quebras de linha da CLI.

Se o FTP mostrar `Failed` e o servidor não registrar conexão, confira no roteador de saída se a OLT recebe um IPv4 público após NAT e se há retorno na TCP 21. Depois confira as portas passivas do servidor e a ACL para o IPv4 de origem observado. Não cole comandos com senha em tickets ou páginas.
