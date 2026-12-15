# Validação em equipamentos reais

Em 15/12/2026, foram feitas consultas de leitura em dois Huawei NE8000 M8 com VRP V800R012C10SPC300, usando SSH e conta cadastrada. A chave de host foi verificada contra o fingerprint aprovado antes da leitura. Nenhuma configuração foi alterada.

## BNG-NE8000

O equipamento aceitou todos os 16 comandos do [catálogo](commands.md), inclusive BGP, OSPF, MPLS, instâncias VPN, domínios, pools e tabela de rotas. `display bgp peer` retornou apenas uma linha, sem peers listados na saída testada. `display ip routing-table` produziu cerca de 4.205 linhas, razão para evitar a consulta em diagnósticos rotineiros.

As tentativas `display environment`, `display access-user count`, `display access-user statistics`, `display radius-server statistics` e `display arp` foram rejeitadas pelo CLI neste firmware/perfil e ficaram fora do leitor. Isso não estabelece que o recurso não exista no equipamento; outras sintaxes ou permissões podem ser necessárias.

## BGP-VS-ADMIN

Foram aceitos `display version`, `display cpu-usage`, `display memory-usage`, `display bgp peer`, `display ospf peer brief` e `display alarm active`. Uma amostra pontual mostrou CPU de 38% e memória de 96% em uso. Não foi investigada a causa ou tendência. A saída de BGP continha peers; seus endereços e estado não são reproduzidos aqui.

O leitor independente desta skill também foi executado no BGP-VS-ADMIN com `known_hosts` criado somente após comparar a chave apresentada ao fingerprint aprovado. As consultas `version`, `cpu`, `memory`, `bgp-peers` e `ospf-peers` passaram em `json-filtrado`. A segunda amostra retornou CPU de 41% e memória de 96% em uso; BGP e OSPF retornaram linhas de dados. Esses números são amostras instantâneas.

Os resultados demonstram aceitação dos comandos testados nesses dois aparelhos. Estado saudável de BGP/OSPF, PPPoE, óptica, redundância e alarmes exige análise dos dados e testes específicos, que não foram simulados aqui.
