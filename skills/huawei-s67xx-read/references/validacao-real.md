# Validação real — Huawei S6730

Em 15/12/2026, o leitor foi executado no SWITCH-BASE, um S6730-H48X6C com VRP V200R019C10SPC500 cadastrado no Backup Manager. A chave SSH foi comparada ao fingerprint aprovado. A conta e a senha ficaram em memória; não foram publicados IPs, nomes de portas, VLANs, MACs, comunidades SNMP, configuração ou saídas brutas.

O switch aceitou `screen-length 0 temporary` e as 25 consultas gerais do [catálogo](commands.md): versão, dispositivo, CPU, memória, temperatura, ventiladores, fontes, alarmes, interfaces, Eth-Trunk, STP, VLAN, LLDP, IP, stack, MAC flapping, ACL, política de tráfego, DHCP snooping, versão SNMP e rotas. O fluxo completo de `read_commands` em `json-filtrado` passou nas primeiras 18 consultas. CPU foi extraída como percentual e a memória retornou total, uso em bytes e percentual; nas amostras, CPU variou entre 11% e 17% e a memória ficou em 18%. `display cpu-usage` produziu centenas de linhas, então o JSON filtrado preserva só os campos reconhecidos.

Cinco consultas parametrizadas também passaram pelo leitor completo: `vlan-id`, `eth-trunk-id`, `interface`, `interface-errors` e `transceiver`. Os IDs foram descobertos nas consultas gerais e não publicados. Uma resposta de transceiver depende de haver módulo na porta escolhida. Os resultados de tabela vazia indicam que o comando respondeu; não confirmam recurso configurado.

O CLI foi executado em `txt`, `json-bruto` e `json-filtrado` com a consulta `version`; os três formatos terminaram com código zero e a versão esperada. Cinco testes locais sem rede passaram, cobrindo a lista permitida, parâmetros, formatos de CPU/memória, rejeição de paginação, erro do CLI e chave ausente.

`display stack topology` e `display port-security` foram rejeitados pelo CLI testado e não entraram no catálogo. A disponibilidade de sintaxe em outro firmware precisa de validação própria. Não houve mudança de configuração, simulação de falha de link, teste de stack defeituoso ou afirmação de saúde de VLAN/LACP com base somente em comando aceito.
