# Validação em equipamentos reais — 15/12/2026

Testes de somente leitura em três CCR1036-8G-2S+ cadastrados no Backup Manager. Credenciais ficaram em memória; a chave SSH foi comparada ao fingerprint SHA256 persistido. Nenhuma senha, IP de cliente, nome de interface, serial, configuração ou log bruto foi incluído aqui. Foi usado o mesmo padrão de transporte SSH do motor de backup, sem invocar `/export`.

| Equipamento | RouterOS | Resultado |
|---|---|---|
| CCR A | 6.45.7 stable | Sem bonding configurado; saúde em pares `chave: valor` |
| CCR B | 7.23.8 long-term | Bonding configurado; saúde em tabela `NAME, VALUE, TYPE` |
| CCR C | 6.45.7 stable | Bonding 802.3ad configurado; saúde em pares `chave: valor` |

As consultas `system`, `identity`, `clock`, `board`, `health`, `log-errors`, `interfaces`, `interface-count`, `ethernet`, `bonding`, `bonding-count`, `bridge-ports`, `bridge-vlans`, `vlans`, `ip-addresses`, `routes`, `route-count`, `arp`, `neighbors`, contagens de firewall, `ppp-count`, `ppp-active`, `queues` e `snmp` responderam nos três. Algumas tabelas estavam vazias; resposta vazia não confirma ausência de configuração no restante da rede.

`bgp6` e `ospf6` responderam no v6. `bgp7-connections`, `bgp7-sessions` e `ospf7` responderam no v7. Caminhos v7 foram rejeitados no v6; `bgp6` foi rejeitado no v7. As tabelas BGP dos equipamentos não demonstraram sessão ativa; por isso o comportamento de falha de peer não foi validado.

No v7, `/interface bonding monitor 0 once` retornou campos `mode`, `active-ports`, `inactive-ports`, `lacp-system-id`, `lacp-system-priority` e `lacp-partner-system-id`. Também respondeu `/interface ethernet monitor [find] once` nos três. O CCR C, em v6.45.7, tem bond 802.3ad, mas rejeitou `bonding monitor`: a documentação oficial situa essa função a partir do v6.48. No CCR A, sem bond configurado, `monitor`/`monitor-slaves` também foram rejeitados. `hotspot-count` foi rejeitado nos v6 por menu ausente e respondeu tabela vazia no v7. Wireless e CAPsMAN foram rejeitados nos equipamentos, coerente com pacote/menu ausente, e não indicam falha do equipamento.

`/system resource print` mostrou versão, CPU, memória e uptime. `/system routerboard print` mostrou modelo e firmware. `/system health print` mostrou temperatura e ventiladores nas duas versões; no v6 também houve estado das fontes. O driver devolve pares filtrados quando reconhece o formato e linhas originais quando não consegue interpretar.

### Coleta adicional no CCR C

- `/ip firewall connection tracking print` respondeu com `max-entries` e `total-entries`. A ocupação variou entre leituras e não mostrou tabela cheia nessa amostra. Valores exatos não são publicados.
- `/ip firewall nat print count-only` respondeu. `/ip firewall nat print stats` respondeu com contadores por regra; a saída bruta não foi publicada por conter endereços e comentários.
- `/ip firewall connection print count-only` respondeu e variou durante a bateria, como esperado para tabela dinâmica. O resultado isolado não identifica causa de carga.
- `/interface print stats`, `/tool profile duration=1` e `/interface ethernet monitor [find] once` responderam. `/tool profile once` foi rejeitado; o parâmetro correto testado nesse v6 foi `duration=1`.
- `bonding` revelou modo `802.3ad` com membros configurados. `bonding-monitor-0` foi rejeitado. Não foi possível confirmar os membros LACP ativos pelo monitor nessa versão; use estado físico e validação no par remoto.
- A API Python foi executada nos formatos `json-bruto` e `json-filtrado` com `system`, `health`, `interface-count` e `bgp`, além de todo o catálogo da versão.

Limites desta rodada: três roteadores, sem mudança de configuração, sem simulação de falha, sem BGP ativo observado, sem Hotspot ativo e sem wireless/CAPsMAN. O bond v6 foi observado, mas o monitor de membros não existe no firmware testado. A leitura de logs pode ser grande e sensível; consulte apenas quando necessário. Comando aceito não significa que a função esteja configurada ou saudável.
