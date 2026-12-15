# Validação em equipamentos reais — 15/12/2026

Rodada inicial de testes de somente leitura em três CCR1036-8G-2S+ cadastrados no Backup Manager. Credenciais ficaram em memória; a chave SSH foi comparada ao fingerprint SHA256 persistido. Nenhuma senha, IP de cliente, nome de interface, serial, configuração ou log bruto foi incluído aqui. Foi usado o mesmo padrão de transporte SSH do motor de backup, sem invocar `/export`.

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

### Consulta adicional no BORDA-GIL

O CCR1036-8G-2S+ BORDA-GIL, cadastrado com RouterOS 6.49.23 e chave SSH aprovada, respondeu às consultas `system`, `bgp`, `ospf`, `health`, `interface-count`, `route-count`, `firewall-filter-count`, `firewall-nat-count`, `ppp-count`, `bonding-count` e `connection-tracking`. A saída de BGP v6 listou quatro peers: dois com flag `E` (a legenda do equipamento define `E` como `established`) e dois sem essa flag. Isso confirma o caminho `bgp6` com sessões estabelecidas. Não foram publicados endereços, nomes de peers ou saídas brutas.

O equipamento não tem bonding configurado e `/interface bonding monitor 0 once` foi rejeitado; essa resposta não testa o suporte do comando no RouterOS 6.49.23. O driver agora permite a consulta desde 6.48, conforme a documentação oficial, e mantém o bloqueio para 6.45.7. A saúde foi interpretada em pares, incluindo temperatura, ventiladores e fontes. As contagens e `connection-tracking` responderam, mas seus valores dinâmicos não foram usados para concluir saturação.

Após incluir CPU/RAM e contagens IPv6 na skill, uma nova leitura do BORDA-GIL em RouterOS 6.49.23 mostrou CPU de 9% e RAM usada de 12,5% (3473,5 MiB livres de 3968 MiB). As consultas de contagem IPv6 responderam com sete endereços, quatro rotas (uma estática e três dinâmicas) e quatro vizinhos. `bgp` continuou resolvendo para `bgp6`, com dois dos quatro peers marcados como estabelecidos; `ospf` resolveu para `ospf6` e respondeu. São fotografias do momento, sem identificação de endereços ou peers. As consultas de contagem de instâncias OSPFv3 são específicas do RouterOS 7 e permanecem bloqueadas no v6.

O fluxo completo de `read_commands` passou com `json-filtrado` em 11 consultas e `json-bruto` em BGP e saúde. A CLI passou com `system` e `bgp` em JSON filtrado. Em todos os casos a chave apresentada pelo SSH foi conferida com o fingerprint aprovado antes da autenticação, e o leitor resolveu `bgp` para `bgp6`. As saídas brutas ficaram somente em memória durante a verificação. Os testes locais cobrem seleção por versão, formatos de saúde, chave SSH divergente, erro de CLI mesmo com código de saída zero, timeout e limite de saída.

### LACP no MK-POP-VARAN

O MK-POP-VARAN com RouterOS 7.23.8 possui um bond `802.3ad` com dois membros configurados. O fluxo completo de `read_commands` respondeu a `system`, `bonding`, `bonding-count`, `bonding-monitor-0`, `ethernet-monitor` e `interfaces`. O monitor mostrou **dois membros ativos, nenhum inativo** e ID do parceiro LACP presente. Não houve alteração de configuração ou teste de falha física.

O RouterOS escreveu o segundo membro ativo em uma linha de continuação. O parser de `json-filtrado` foi corrigido para incluir essa linha em `active-ports`; antes ele mostrava só o primeiro membro. A leitura real após a correção contou os dois. Seis testes locais passaram, incluindo regressão para portas em várias linhas. Não foram registrados nomes das portas nem IDs LACP neste documento.

### Bonding no LIDNET-BORDA

O LIDNET-BORDA, com RouterOS 7.18, possui um bond em modo `balance-rr`. O fluxo `read_commands` em JSON bruto e filtrado mostrou quatro portas ativas, nenhuma inativa e nenhum ID de parceiro LACP no monitor. A consulta `ethernet-monitor` também respondeu. Esse bond **não usa LACP**, que requer modo `802.3ad`; portanto a leitura valida a compatibilidade do parser com outro modo de bonding, sem substituir o teste LACP no MK-POP-VARAN. Não houve alteração de configuração.

### BNG PPPoE no LIDNET-BNG

O LIDNET-BNG, com RouterOS 7.18, foi consultado por SSH na porta externa cadastrada após a aprovação da chave de host. O fluxo completo de `read_commands` em `json-filtrado` respondeu a `system`, `board`, `health`, `interface-count`, `route-count`, `ppp-count`, `pppoe-active-count`, `pppoe-server-count`, `connection-tracking` e `firewall-nat-count`. As novas consultas específicas de PPPoE também foram verificadas diretamente na CLI antes de entrar no catálogo.

Duas leituras próximas contaram 949 e 950 sessões PPPoE ativas e duas entradas de servidor PPPoE configuradas. `ppp-count` coincidiu com a contagem PPPoE nessas leituras. A saúde expôs temperatura do chassi/CPU/SFP e ventiladores. `connection-tracking` informou zero entradas no instante observado; a ausência de regras NAT e de entradas de conntrack nesse BNG não foi classificada como falha. Nenhum nome, endereço ou saída de sessão de assinante foi armazenado. Os seis testes locais continuaram passando após a inclusão das consultas.

`/system resource print` mostrou CPU entre 7% e 19% em amostras próximas, com 4096 MiB de RAM total e aproximadamente 25,5% em uso. O campo calculado `memory-used-percent` da skill coincidiu com esse percentual na leitura real. OSPF no RouterOS 7 mostrou uma instância, nenhuma instância OSPFv3 e um vizinho em estado `Full`. As consultas IPv6 responderam com 828 endereços, 2.354 rotas e 1.846 vizinhos em uma amostra; entre as rotas havia uma marcada como estática e 2.353 como dinâmicas. Esses números variaram entre amostras. A distinção estático/dinâmico é a flag da rota, não a política de atribuição de prefixos aos assinantes. Nenhum endereço IPv6 ou ID de vizinho foi publicado.

Limites desta rodada: seis roteadores, sem mudança de configuração nem simulação de falha; apenas o BORDA-GIL apresentou BGP estabelecido. Não foram observados Hotspot ativo nem wireless/CAPsMAN. O bond v6.45.7 foi observado, mas o monitor de membros não existe nesse firmware; no v6.49.23 não havia bond. O bond `802.3ad` v7 foi observado com dois membros ativos, sem simulação de membro inativo. O `balance-rr` do LIDNET-BORDA não confirma negociação LACP. No BNG foram lidas apenas contagens de PPPoE, sem inspecionar sessões individuais. A leitura de logs pode ser grande e sensível; consulte apenas quando necessário. Comando aceito não significa que a função esteja configurada ou saudável.
