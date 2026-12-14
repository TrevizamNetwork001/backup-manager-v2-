# Trocar o método de backup de um equipamento

Este procedimento cobre a troca entre **SSH Pull** e **FTP Push** de um mesmo equipamento. Para comandos e limites de suporte, escolha o [guia do fabricante e modelo](WIKI_EQUIPAMENTOS.md).

## Antes de mudar

1. Confirme no cadastro **fabricante, plataforma e modelo** e abra o guia correspondente.
2. Confira qual política e associação estão ativas e se há backup recente íntegro pelo método atual.
3. Prepare **uma nova associação para o novo método**. Não altere o método da política antiga: execuções históricas continuam vinculadas a ela. Não apague a associação antiga enquanto valida a nova.
4. Anote quem inicia cada transferência: em SSH Pull é o Backup Manager; em FTP Push é o equipamento. O rótulo `manual` da política FTP significa que o agendador do Backup Manager não inicia esse envio.

## De SSH Pull para FTP Push

1. Confirme no [índice de equipamentos](WIKI_EQUIPAMENTOS.md) que o modelo aceita FTP Push.
2. Crie uma conta FTP **Backup** exclusiva para o equipamento e associe a política FTP Push compatível. Confira conta ativa e provisionada.
3. No painel, cadastre o **IPv4 de origem visto pelo servidor FTP após NAT** em [Origens permitidas no FTP](FTP_ACCESS_CONTROL.md). Confira o indicador **Aplicada no firewall**.
4. Configure destino, credencial e agendamento **no equipamento**, conforme o guia de seu modelo.
5. Faça o teste previsto no guia. Confirme no painel **novo recibo Armazenado**, execução **FTP recebido / Concluído** e **artefato íntegro**. Uma conexão FTP ou mensagem de sucesso na CLI, isoladamente, não comprova o backup.
6. Depois do primeiro artefato FTP válido, desative somente a **associação SSH desse equipamento** se não quiser manter as duas coletas. Preserve a política e o histórico SSH. Observe outro ciclo para confirmar a agenda do equipamento.

O upload espontâneo cria uma execução `ftp_received` quando chega. O modo de disparar um teste depende do modelo e está descrito no respectivo guia.

## De FTP Push para SSH Pull

1. Cadastre uma credencial SSH ativa, teste conexão e autenticação, confira a chave do host e associe a política SSH Pull compatível.
2. Execute um backup manual por SSH e confirme execução concluída e artefato íntegro. O teste de credencial sozinho não comprova leitura da configuração.
3. Desative a associação FTP do equipamento se a troca for definitiva. Revise também o agendamento no próprio equipamento e a conta FTP para evitar envios sem associação válida. Preserve o histórico FTP.
4. Se o SSH falhar apenas a partir do servidor de backup, confira [SSH Pull com NAT](SSH_NAT.md); a ACL SSH do equipamento é separada da lista de origens FTP do painel.

## Conferir o resultado

A lista de equipamentos pode mostrar os dois métodos durante a transição. Filtre as execuções por equipamento e política para verificar cada método separadamente. Um primeiro envio FTP ou backup SSH manual valida o transporte; a periodicidade só fica comprovada após um ciclo no horário configurado.
