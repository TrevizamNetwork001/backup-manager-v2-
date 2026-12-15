# Validação em equipamentos reais — 15/12/2026

Testes de somente leitura em dois CCR1036-8G-2S+ cadastrados no Backup Manager. Credenciais ficaram em memória; a chave SSH foi comparada ao fingerprint SHA256 persistido. Nenhuma senha, IP de cliente, nome de interface, serial, configuração ou log bruto foi incluído aqui. Foi usado o mesmo padrão de transporte SSH do motor de backup, sem invocar `/export`.

| Equipamento | RouterOS | Resultado |
|---|---|---|
| MK-1 | 6.45.7 stable | 19 interfaces; 0 bond; saúde em pares `chave: valor`; 1 PPP ativo na fotografia |
| MK-13 | 7.23.8 long-term | 20 interfaces; 1 bond; saúde em tabela `NAME, VALUE, TYPE`; 0 PPP ativo na fotografia |

As consultas `system`, `identity`, `clock`, `board`, `health`, `log-errors`, `interfaces`, `interface-count`, `ethernet`, `bonding`, `bonding-count`, `bridge-ports`, `bridge-vlans`, `vlans`, `ip-addresses`, `routes`, `route-count`, `arp`, `neighbors`, contagens de firewall, `ppp-count`, `ppp-active`, `queues` e `snmp` responderam nos dois. Algumas tabelas estavam vazias; resposta vazia não confirma ausência de configuração no restante da rede.

`bgp6` e `ospf6` responderam no v6. `bgp7-connections`, `bgp7-sessions` e `ospf7` responderam no v7. Caminhos v7 foram rejeitados no v6; `bgp6` foi rejeitado no v7. As tabelas BGP dos equipamentos não demonstraram sessão ativa; por isso o comportamento de falha de peer não foi validado.

No v7, `/interface bonding monitor 0 once` retornou campos `mode`, `active-ports`, `inactive-ports`, `lacp-system-id`, `lacp-system-priority` e `lacp-partner-system-id`. Também respondeu `/interface ethernet monitor [find] once` nos dois. No v6, sem bond configurado, `monitor`/`monitor-slaves` foram rejeitados; não extrapole o resultado para outro v6 com bonding. `hotspot-count` foi rejeitado no v6 por menu ausente e respondeu 0 no v7. Wireless e CAPsMAN foram rejeitados nos dois, coerente com pacote/menu ausente, e não indicam falha do equipamento.

`/system resource print` mostrou versão, CPU, memória e uptime. `/system routerboard print` mostrou modelo e firmware. `/system health print` mostrou temperatura e ventiladores nas duas versões; no v6 também houve estado das fontes. O driver devolve pares filtrados quando reconhece o formato e linhas originais quando não consegue interpretar.

Limites desta rodada: dois roteadores, sem mudança de configuração, sem simulação de falha, sem BGP ativo observado, sem Hotspot ativo, sem wireless/CAPsMAN e sem bonding no v6. A leitura de logs pode ser grande e sensível; consulte apenas quando necessário. Comando aceito não significa que a função esteja configurada ou saudável.
