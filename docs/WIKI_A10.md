# Wiki: backup do A10 Thunder TH1040

**Modelo de campo:** Thunder TH1040, ACOS 4.1.4-GR1-P14 build 42. **Método homologado:** execução manual iniciada pelo Backup Manager, controle SSH e envio do pacote completo `.tar.gz` pelo A10 a um SFTP restrito. `A10-EXEMPLO` é um nome fictício usado nos passos.

No inventário do lab, esse TH1040 está cadastrado como **Firewall**, função **CGNAT**. A política usa o escopo técnico **equipamentos de rede**, que também abrange firewalls. Esse escopo não valida outros modelos: o driver atual exige ACOS 4.1.4-GR1-P14 e o fluxo de backup foi homologado no TH1040. Um Thunder 3030S precisa ter versão, comandos e transferência testados antes de receber uma política de backup operacional.

## Preparar

1. Cadastre `A10-EXEMPLO` como equipamento de rede com IP da interface **Management** e credencial SSH ativa. Substitua o nome pelo do equipamento real e confirme a chave de host. `192.0.2.20` é um IP ilustrativo; use o endereço real dessa interface.
2. Confirme a política padrão **A10 Backup Completo** (`a10_system`, formato binário, agenda **manual**). O nome é genérico para equipamentos A10 de rede; ele não homologa automaticamente todos os modelos e versões. A política aparece no catálogo mesmo sem equipamento A10 e fica inativa quando a integração está desligada. Depois de preparar e habilitar a integração, ative e associe a política ao equipamento validado. O receptor SFTP restrito deve estar acessível a partir da interface Management do equipamento.
3. Confirme conectividade da origem Management até o destino SFTP do Backup Manager na porta TCP 22. O FTP da porta 21 é outro serviço e não participa desse fluxo.

## Executar no painel

Em **Equipamentos → A10-EXEMPLO → Ações → Executar backup A10**, inicie uma execução e acompanhe seu detalhe. O Backup Manager entra no A10, verifica a versão, chama o backup system via SFTP e responde aos prompts. O driver utiliza a interface Management e não salva um perfil de destino permanente no A10; portanto, **não é necessário cadastrar manualmente um backup periódico no equipamento** para esse método.

Na CLI P14, a ajuda `backup system ?` mostrou a opção `use-mgmt-port` e destino `sftp://[user@]host/file`. A URL e a senha de cada transferência são geradas/usadas pelo fluxo do servidor; não copie o comando de uma execução antiga nem publique credenciais.

## Validar

A execução deve ficar **Concluída** e gerar um artefato `.tar.gz` disponível com tamanho e SHA-256 válidos. Na execução de campo #211, o artefato #72 passou na verificação física. O pacote original pode ser baixado; a visualização de configuração A10 no painel mostra `startup-config.pri`/`.sec` quando disponível. O modo automático e a restauração não foram homologados.

Procedimento detalhado, limitações de versão e histórico: [A10 Networks / ACOS CGNAT](A10_BACKUP.md).
