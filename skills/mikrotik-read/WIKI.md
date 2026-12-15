# Wiki de diagnóstico MikroTik

Esta Wiki usa somente consultas disponíveis em `scripts/read_mikrotik.py`. Para instalação, autenticação SSH e formatos TXT/JSON, comece pelo [README](README.md). Consulte o [catálogo](references/commands.md) para todos os nomes aceitos e a [validação real](references/validacao-real.md) para os resultados efetivamente observados.

## Sequência inicial

```bash
python3 scripts/read_mikrotik.py --query system --query board --query health --query clock --format json-filtrado
```

Anote versão, uptime, CPU, memória, modelo, firmware e sensores. Compare CPU e temperaturas ao histórico do próprio equipamento; uma leitura isolada não determina degradação. No RouterOS 6.45.7 testado, `/system health print` vem em pares `chave: valor`; no RouterOS 7.23.8, veio em tabela `NAME, VALUE, TYPE`. O driver reconhece os dois formatos.

## CGNAT e tabela de conexões

```bash
python3 scripts/read_mikrotik.py --query connection-tracking --query firewall-connections-count --query firewall-nat-count --format json-filtrado
python3 scripts/read_mikrotik.py --query firewall-nat-stats --query cpu-profile --query interface-stats --format json-bruto
```

1. Leia `max-entries` e `total-entries` em `connection-tracking`; calcule `total-entries / max-entries`. A documentação oficial define esses campos como limite e ocupação da tabela. Uma fotografia baixa ou alta não informa pico, perda de sessões ou tendência.
2. Compare `firewall-connections-count` com `total-entries`. Os valores podem mudar entre comandos, pois as conexões são dinâmicas.
3. `firewall-nat-count` indica quantas regras NAT existem. Não mede carga nem prova que todas recebem tráfego.
4. `firewall-nat-stats` traz contadores por regra. Leia a evolução em dois instantes antes de interpretar regra ociosa; o texto pode conter IPs públicos/privados e comentários.
5. `cpu-profile` amostra um segundo. Correlacione com `cpu-load` em `system`, memória disponível, erros em `log-errors` e tráfego de `interface-stats`. Não atribua gargalo apenas ao número de conexões.

No CCR com RouterOS 6.45.7 testado para CGNAT, todas essas consultas responderam. A ocupação de conntrack variou entre leituras e não demonstrou tabela cheia; os valores exatos não são publicados. Uma única leitura não caracteriza saturação.

## BNG PPPoE

```bash
python3 scripts/read_mikrotik.py --query pppoe-active-count --query pppoe-server-count --query interface-count --query route-count --format json-filtrado
python3 scripts/read_mikrotik.py --query system --query health --format json-filtrado
```

`pppoe-active-count` conta apenas sessões PPPoE ativas; `ppp-count` inclui todos os serviços PPP. `pppoe-server-count` conta entradas de servidor configuradas, sem indicar se estão habilitadas ou recebendo sessões. Compare contagens e recursos do equipamento ao histórico em mais de um instante. Interfaces e rotas podem variar com a criação e remoção de sessões; contagens altas, sozinhas, não demonstram falha. Evite `ppp-active` em relatórios porque a saída contém identificadores e endereços de assinantes.

No LIDNET-BNG com RouterOS 7.18, as consultas responderam por SSH com chave aprovada. Duas leituras próximas mostraram 949 e 950 sessões PPPoE ativas, com duas entradas de servidor configuradas. A variação é normal para uma tabela dinâmica e não foi usada para inferir instabilidade.

Para CPU e RAM, `system` traz `cpu-load`, `free-memory` e `total-memory`. Em `json-filtrado`, `memory-used-percent` calcula `(total-memory - free-memory) / total-memory`; compare leituras ao longo do tempo. Para OSPF no RouterOS 7, use `ospf-instance-count`, `ospfv3-instance-count` e `ospf-neighbor-count`; veja `ospf` somente quando precisar confirmar o estado dos vizinhos. Para IPv6, `ipv6-address-count`, `ipv6-route-count`, `ipv6-static-route-count`, `ipv6-dynamic-route-count` e `ipv6-neighbor-count` fornecem contagens sem expor endereços.

No LIDNET-BNG houve uma instância OSPF, nenhum OSPFv3 e um vizinho em `Full` na amostra. O IPv6 tem endereços e rotas, mas não há evidência de OSPFv3 configurado. Uma rota IPv6 tinha flag estática e 2.353 tinham flag dinâmica; isso classifica as **rotas no RouterOS**, não a política de atribuição dos prefixos IPv6 aos clientes. Sessões PPPoE podem criar rotas dinâmicas mesmo quando o prefixo atribuído a cada cliente é fixo.

## Bonding e LACP

```bash
python3 scripts/read_mikrotik.py --query bonding --query bonding-count --query ethernet-monitor --format json-bruto
python3 scripts/read_mikrotik.py --query bonding-monitor-0 --format json-bruto
```

Primeiro confirme `mode=802.3ad`, membros configurados e estado do bond. Depois confira cada porta física: `status`, velocidade, duplex, SFP e perda óptica, quando o hardware expuser esses campos. Em versões que suportam `bonding-monitor-0`, compare `active-ports`, `inactive-ports` e ID do parceiro LACP. Se houver membro inativo, valide o lado remoto antes de concluir causa.

Um dos CCR testados tem bond 802.3ad no RouterOS 6.45.7 e rejeitou `/interface bonding monitor 0 once`; a [documentação oficial de Bonding](https://help.mikrotik.com/docs/spaces/ROS/pages/8323193/Bonding) informa que o monitor foi introduzido no RouterOS 6.48. Portanto, nessa versão o diagnóstico usa `bonding`, `interfaces`, `interface-stats` e `ethernet-monitor`. A configuração de membros não prova negociação LACP ativa.

## Roteamento e acesso

```bash
python3 scripts/read_mikrotik.py --query routes --query bgp --query ospf --query log-errors --format json-bruto
python3 scripts/read_mikrotik.py --query ppp-count --query ppp-active --format json-bruto
```

`bgp` e `ospf` escolhem o caminho conforme a versão detectada. Distinga tabela vazia, sessão configurada e sessão estabelecida. `ppp-count` é uma fotografia; `ppp-active` pode revelar usuários e endereços. Logs podem conter dados operacionais sensíveis. Não compartilhe saídas brutas sem revisão.

## Saídas e falhas

- `txt`: resposta original, sem rótulo. Use uma consulta por vez se precisar associar texto ao comando.
- `json-bruto`: `results[].output` preserva o texto. Útil para auditoria e parser externo.
- `json-filtrado`: `results[].data` contém pares ou contagem quando o formato é reconhecido; outras tabelas aparecem em `lines`.
- `Comando rejeitado`: menu ausente, sintaxe incompatível ou pacote não instalado. O RouterOS às vezes retorna código SSH 0 mesmo com erro de CLI; o driver detecta a mensagem.
- Falha de chave SSH: confira o fingerprint por canal confiável. Não desative a verificação.
- `Tempo esgotado` ou saída acima do limite: reduza a consulta ou aumente `--timeout`; o driver não imprime resultado parcial.

## Fontes oficiais

- [CLI RouterOS](https://help.mikrotik.com/docs/spaces/ROS/pages/328134/Command%2BLine%2BInterface): sintaxe de `print`, caminhos e argumentos.
- [SSH RouterOS](https://help.mikrotik.com/docs/spaces/ROS/pages/132350014/SSH): execução remota.
- [NAT e CGNAT](https://help.mikrotik.com/docs/spaces/ROS/pages/3211299/NAT): NAT444 e implicações para recursos do roteador.
- [Connection tracking](https://help.mikrotik.com/docs/spaces/ROS/pages/130220087/Connection%20tracking): `max-entries` e `total-entries`.
- [Bonding](https://help.mikrotik.com/docs/spaces/ROS/pages/8323193/Bonding): monitor e modos LACP.
- [Skill de referência fornecida pelo usuário](https://github.com/clfigueiredo/hermes-infra-skills/tree/main/.hermes/skills/forumtelecom/mikrotik-ops): ideias de domínios; exemplos que alteram configuração não são executados pelo driver.
