# Catálogo de consultas

Passe o nome com `--query`. Todos os comandos são execuções SSH de leitura, sem `file=`, `follow` ou escrita. A versão é sempre lida primeiro com `/system resource print`.

| Consulta | Comando | Uso |
|---|---|---|
| `system`, `identity`, `clock` | `/system resource print`, `/system identity print`, `/system clock print` | Versão, CPU, memória, uptime, identidade e hora |
| `board`, `health` | `/system routerboard print`, `/system health print` | Modelo, firmware, sensores, fonte e ventiladores |
| `log-errors` | `/log print where topics~"error|critical"` | Erros e alertas locais; pode conter dados sensíveis |
| `interfaces`, `interface-count`, `interface-stats`, `ethernet`, `ethernet-monitor` | `/interface print terse`, `/interface print count-only`, `/interface print stats`, `/interface ethernet print terse`, `/interface ethernet monitor [find] once` | Estado, quantidade, contadores, portas físicas e link/SFP |
| `bonding`, `bonding-count`, `bonding-monitor-0` | `/interface bonding print detail`, `/interface bonding print count-only`, `/interface bonding monitor 0 once` | Configuração e estado do primeiro bond; monitor disponível desde v6.48 e confirmado com bond no v7 testado |
| `bridge-ports`, `bridge-vlans`, `vlans` | `/interface bridge port print terse`, `/interface bridge vlan print terse`, `/interface vlan print terse` | L2 e VLAN |
| `ip-addresses`, `routes`, `route-count`, `arp`, `neighbors` | `/ip address print terse`, `/ip route print terse`, `/ip route print count-only`, `/ip arp print terse`, `/ip neighbor print terse` | IP, rotas e vizinhança |
| `bgp` | v6 `/routing bgp peer print detail`; v7 `/routing/bgp/session print detail` | Peers/sessões BGP conforme versão |
| `bgp6`, `bgp7-connections`, `bgp7-sessions` | Caminhos explícitos para v6/v7 | Configuração e sessões; pares sem BGP podem dar tabela vazia |
| `ospf`, `ospf6`, `ospf7` | `/routing ospf neighbor print detail` ou `/routing/ospf/neighbor print detail` | Vizinhos OSPF |
| `firewall-filter-count`, `firewall-nat-count`, `firewall-connections-count` | `/ip firewall ... print count-only` | Quantidade de regras/conexões, sem listar regras |
| `firewall-nat-stats`, `connection-tracking` | `/ip firewall nat print stats`, `/ip firewall connection tracking print` | Contadores NAT e capacidade/uso da tabela de conexões; saída NAT pode conter IPs |
| `cpu-profile` | `/tool profile duration=1` | Amostra de CPU por um segundo; não é média contínua |
| `ppp-count`, `ppp-active`, `hotspot-count` | `/ppp active print count-only`, `/ppp active print terse`, `/ip hotspot active print count-only` | Sessões; Hotspot requer pacote/menu disponível |
| `queues`, `snmp`, `wireless-count`, `capsman-count` | `/queue tree print terse`, `/snmp print`, registros wireless/CAPsMAN `count-only` | QoS, monitoramento e rádio; pacote pode estar ausente |

Diagnóstico sugerido: `system` + `health` + `board`; depois `interfaces` e `ethernet-monitor`; para agregação, `bonding` + `bonding-monitor-0` (somente quando suportado) + estado das portas; para roteamento, `routes` + `bgp`/`ospf` + `log-errors`; para CGNAT, `connection-tracking`, `firewall-connections-count`, `firewall-nat-count`, `firewall-nat-stats`, `cpu-profile` e `interface-stats`. Uma contagem é fotografia do momento e pode mudar entre comandos. Compare `total-entries` com `max-entries`; uma única leitura não prova saturação.
