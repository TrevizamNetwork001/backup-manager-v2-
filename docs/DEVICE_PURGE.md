# Exclusão completa de equipamento

Use **Equipamentos → Excluir equipamento** quando um equipamento foi substituído e o histórico antigo não deve permanecer. Para trocar, por exemplo, um MikroTik de CGNAT por um A10, cadastre o A10 como novo equipamento. O sistema impede a troca de fabricante do registro antigo quando há vínculos históricos.

## Antes de confirmar

A tela apresenta quantidades de credenciais, associações de políticas, execuções, arquivos de backup, conta FTP e recebimentos. Apenas usuários com `devices.delete` podem confirmar; se houver conta FTP, também é necessário `ftp.delete`. Digite `EXCLUIR EQUIPAMENTO NOME-DO-EQUIPAMENTO` exatamente como exibido.

O procedimento desativa o equipamento e bloqueia a solicitação enquanto houver backup na fila ou em execução. Se existir conta FTP, primeiro solicita sua revogação pelo processo seguro do PureDB no modo **conta e todos os dados**. Após a revogação, remove recebimentos FTP e respectivos arquivos, backups restantes, execuções, credenciais, associações, integração FTP e o equipamento. O scheduler tenta concluir exclusões pendentes a cada minuto. Um erro de integridade ou de acesso a arquivos mantém o equipamento desativado e o pedido pendente; o motivo aparece na tela de exclusão. Corrija a causa antes de nova tentativa automática.

Os arquivos de backup são verificados por caminho, tamanho e SHA-256 antes da remoção. A exclusão de arquivos e registros é isolada para permitir restauração se a transação do banco falhar. A auditoria vinculada ao equipamento, suas execuções, arquivos, credenciais e conta FTP é removida; fica um evento resumido de exclusão com nome e ID do equipamento, usuário, IP de origem quando disponível e quantidades removidas. Notificações vinculadas também são removidas.

Políticas compartilhadas e o Site / POP permanecem, pois podem servir a outros equipamentos. Scripts já instalados no próprio equipamento não são acessíveis pela exclusão do painel e devem ser retirados diretamente nele. Cópias externas, como Dropbox, não são apagadas por este fluxo.

## Espaço usado pelos backups

Em **Saúde do sistema → Backups armazenados**, o painel mostra a soma dos tamanhos dos artefatos locais registrados como disponíveis e a quantidade de arquivos. O cartão **Uso do armazenamento** continua mostrando o uso de todo o volume, inclusive banco, logs e outros arquivos nele presentes. A soma dos backups segue os registros validados do Backup Manager; ela não inclui cópias externas nem arquivos FTP ainda não processados.
