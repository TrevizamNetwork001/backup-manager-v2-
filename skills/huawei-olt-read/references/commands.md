# Consultas Huawei OLT MA5600/MA5800

Exemplos para `--command`. Os comandos dependem do modelo, firmware e modo de CLI. Comece pelos de sistema; para uma ONT, confirme F/S/P e ONT-ID antes de consultar detalhes. O driver entra em `config`; `--gpon F/S` entra também em `interface gpon F/S`. Os comandos sem interface rodam no modo `config`.

| Assunto | Comando | Contexto |
| --- | --- | --- |
| Versão e placas | `display version`, `display board 0`, `display sysuptime` | Sem `--gpon` |
| CPU e temperatura da placa | `display cpu 0/8`, `display temperature 0/8` | Sem interface; substitua pelo slot mostrado em `display board 0` |
| Memória da placa | `display mem 0/8` | Sem interface; `display memory` foi rejeitado, `display mem F/S` respondeu em R018/R019/R021 |
| Patch e detalhe da placa | `display patch all`, `display board 0/1` | Sem interface; o detalhe da placa pode ser grande |
| Alarmes ativos | `display alarm active all` | Sem interface; pode retornar uma lista grande |
| Histórico de alarmes | `display alarm history all` | Sem interface; pode retornar uma lista grande |
| ONT por serial | `display ont info by-sn 48575443A1B2C3D4` | Sem `--gpon` |
| ONTs descobertas | `display ont autofind all` | Sem `--gpon`; confira suporte no firmware |
| ONTs da porta | `display ont info 0 all` | `--gpon 0/1` para a porta PON 0 do slot 1 |
| Estado/configuração da PON | `display port info 0`, `display port state 0` | `--gpon F/S`; responderam em R018/R019/R021 |
| Tráfego instantâneo da ONT | `display ont traffic 0 1` | `--gpon F/S`; não confunda uma amostra de 0 kbps com falha |
| Sinal óptico | `display ont optical-info 0 1` | `--gpon 0/1` para PON 0, ONT-ID 1 |
| Portas Ethernet da ONT | `display ont port state 0 1 eth-port all` | `--gpon 0/1` para PON 0, ONT-ID 1 |
| Serviços | `display service-port all`, `display service-port vlan 3713` | Sem `--gpon`; consultas grandes podem demorar |
| MACs | `display mac-address vlan 3713`, `display mac-address service-port 100` | Sem `--gpon` |
| Uplink da MA5800 | `display port state all`, `display port ddm-info 0`, `display port traffic 0` | `--interface 'mpu 0/8'`; use o slot da placa de controle |
| Uplink da MA5680T com X2CS | `display port state all`, `display port ddm-info 1`, `display port opticstate 1`, `display port traffic 1` | `--interface 'giu 0/17'`; confirme slot e porta online em `display board 0` e `display port state all` |
| Agregação/LACP | `display link-aggregation all`, `display lacp link-aggregation summary`, `display link-aggregation 0/8/0`, `display lacp link-aggregation verbose 1` | Sem interface; descubra master e grupo antes dos detalhes; veja [link-aggregation.md](link-aggregation.md) |
| Portas da SCUN na MA5680T | `display port state all`, `display port traffic 0` | `--interface 'scu 0/7'`; nesse equipamento, as quatro portas da SCUN estavam sem módulo |
| Logs | `display log all` | Sem interface; atenção ao volume |

Para consultas adicionais de gerência, GPON e VLAN extraídas das páginas ERtech, com o resultado de testes por modelo, veja [ertechnol.md](ertechnol.md).
Para atendimento de ONT e interpretação de `dying-gasp`/`LOSi`, veja [diagnostico-onu.md](diagnostico-onu.md).
Para a bateria real ampliada em três OLTs, veja [validacao-real.md](validacao-real.md) e o [registro JSON](validacao-real-2026-12-15.json).
Para as formas confirmadas por firmware, inclusive `display resource occupancy mem`, `display data sync state` e `display traffic table ip from-index 0`, veja [compatibilidade-versoes.md](compatibilidade-versoes.md).

Exemplo de diagnóstico por SN: consulte `display ont info by-sn <SN>` para obter F/S/P e ONT-ID. Depois use `--gpon <F>/<S>` com `display ont optical-info <P> <ONT-ID>` e, se necessário, `display ont port state <P> <ONT-ID> eth-port all`. Faça as consultas em duas invocações porque o primeiro comando roda fora da interface GPON.

Não copie comandos de alteração das fontes, como `ont add`, `ont reset`, `service-port` de criação, `save` ou `reboot`. O driver só aceita `display`. Evite `display current-configuration` em relatórios compartilhados: a saída pode conter informações sensíveis.

Validação de campo em 15/12/2026: `display version`, `display board 0`, `display alarm active all`, `display alarm history all`, CPU e temperatura por slot funcionaram em uma MA5800-X15, uma MA5800-X17 e uma MA5680T. `interface mpu` com estado, DDM e tráfego do uplink funcionou nas duas MA5800. Na MA5680T, o uplink ativo da placa X2CS foi acessado por `interface giu`; estado, DDM, módulo óptico e tráfego funcionaram na porta 1. A leitura de ONT, potência óptica e estado das portas Ethernet funcionou nas duas famílias, e a busca por SN funcionou na MA5680T. `display alarm active`, `display cpu` e `display temperature` sem parâmetros retornaram erro de comando incompleto nesses firmwares. `display ont autofind all` retornou a mensagem de que não há ONTs descobertas; o driver preserva essa resposta como resultado vazio.

Fontes: [comandos básicos MA5800](https://iatecnologia.net/comandos-basicos-olt-huawei-ma5800/), [operações Huawei OLT](https://github.com/clfigueiredo/hermes-infra-skills/blob/main/.hermes/skills/forumtelecom/olt-huawei-ops/SKILL.md), [Netmiko na OLT Huawei](https://iatecnologia.net/netmiko-python-olt-huawei/).
