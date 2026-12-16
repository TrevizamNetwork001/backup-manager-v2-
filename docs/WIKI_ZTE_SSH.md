# Backup de OLTs ZTE por SSH Pull

Este guia cobre o método `ssh_pull/config` para OLTs ZTE. A implementação usa o mesmo driver para a plataforma **ZTE / OLT**, mas cada modelo e firmware precisa de teste próprio. Para envio pela OLT via FTP, escolha o [guia do modelo](WIKI_EQUIPAMENTOS.md#olts).

## Preparar no painel

1. Cadastre a OLT como **ZTE / OLT** com o IP de gerenciamento alcançável pelo Backup Manager.
2. Cadastre uma credencial SSH ativa com a porta correta e teste a conexão. Confira e autorize a chave do host pelo fluxo do painel.
3. Associe a política **ZTE OLT SSH** com método `ssh_pull` e artefato `config`. Em instalação nova, ela vem com agenda diária às **01:30**. O usuário precisa alcançar o prompt privilegiado `#` e poder ler a configuração.

## Testar a coleta

Use **Executar backup** no painel. O driver abre uma sessão SSH, executa `terminal length 0` e `show running-config`, aguarda o retorno do prompt e salva o texto. Confira execução **Concluída**, artefato disponível e integridade. O teste de credencial sozinho confirma acesso, não a leitura completa da configuração.

Se falhar, confira conectividade, usuário, porta, chave SSH, privilégio, paginação e prompt da CLI. Um `SSH_TIMEOUT` também pode indicar problema de rota ou ACL; veja [SSH com NAT](SSH_NAT.md).

## Limite de validação

A execução SSH foi confirmada em uma C650 com artefato íntegro; os comandos foram conferidos manualmente em C350M e C600. Isso não homologa automaticamente todas as versões C3xx, C6xx ou Titan. Faça um teste manual e examine o arquivo antes de configurar agenda. O artefato SSH é textual; o arquivo enviado por FTP é outro fluxo e pode ter formato diferente.
