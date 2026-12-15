# Validação completa de leitura em OLTs reais — 15/12/2026

Esta rodada executou os comandos documentados na skill em **três OLTs cadastradas no Backup Manager**, com a chave SSH de cada equipamento conferida contra o fingerprint já aprovado. Todas as consultas foram `display`. A sessão seguiu `undo interactive`, `undo smart`, `scroll`, `enable` quando necessário, `config` e, para PON/uplink, `interface ...`. Os testes foram executados pelo mesmo módulo Python usado pelo driver; TXT, JSON bruto e JSON filtrado foram testados também pela CLI pública.

O [registro JSON dos 170 comandos](validacao-real-2026-12-15.json) informa modelo, contexto, comando, status, tamanho da resposta e fatos seguros. Serial, MAC, IP, descrição, credenciais, configurações completas e respostas brutas de clientes não foram gravados no registro. Consultas de ONT detalhada usam `<ONT-ID>` no registro. `ok` indica resposta da CLI; `empty`, consulta válida sem registros; `absent`, objeto ou recurso ausente; `rejected`, erro de sintaxe ou operação indisponível para aquela amostra.

## 1. Chassi, placas e firmware

| OLT | `display version` | `display board 0` | Placas de controle, PON e uplink observadas |
| --- | --- | ---: | --- |
| MA5800-X15 | `MA5800V100R021C11`, `SPH306` | 10 linhas de placa | `H902MPLA` ativo no slot 8 e standby no 9; seis placas GPON nos slots 1–6; `H901PILA` nos slots 18–19 |
| MA5800-X17 | `MA5800V100R019C11`, `SPH308` | 10 linhas de placa | `H902MPLB` ativo no slot 9 e standby no 10; seis placas GPON nos slots 1–6; `H902PILA` nos slots 20–21 |
| MA5680T | `MA5600V800R018C10`, `SPH102` | 14 linhas de placa | `H802SCUN` ativo no slot 7 e standby no 8; dez placas `GPFD` nos slots 2–4 e 9–15; `H801X2CS` nos slots 17–18 |

As linhas de `display board 0` vieram com estado `Normal`, `Active_normal` ou `Standby_normal` para as placas listadas. O inventário completo foi consultado; CPU e temperatura foram amostradas em placa de controle, placa GPON e, na MA5680T, uplink:

| OLT / slot | CPU | Temperatura | Observação |
| --- | ---: | ---: | --- |
| X15 `0/8` controle | 6% | 19 °C | Leitura instantânea |
| X15 `0/1` GPON | 29% | 26 °C | Leitura instantânea |
| X17 `0/9` controle | 8% | 33 °C | Leitura instantânea |
| X17 `0/1` GPON | 11% | 32 °C | Leitura instantânea |
| MA5680T `0/7` controle | 39% | 45 °C | Leitura instantânea |
| MA5680T `0/9` GPON | 12% | 38 °C | Leitura instantânea |
| MA5680T `0/17` uplink X2CS | não disponível | 38 °C | A CLI respondeu que esta placa não suporta contagem de CPU |

Esses valores são uma fotografia do teste, sem limite de alarme presumido. `display sysuptime`, relógio, NTP, auto save, prioridade de syslog, perfis de linha e serviço, alarmes ativos/históricos e logs responderam nas três OLTs.

## 2. Alarmes reais

`display alarm active all` retornou **380 registros na X15, 81 na X17 e 172 na MA5680T** em uma leitura posterior da mesma rodada. A contagem foi feita pelas linhas `ALARM NAME`; cada registro também tinha campos de parâmetros, causa e recomendação, que não foram publicados. O número pode mudar a qualquer momento. As categorias mais frequentes foram:

| OLT | Dying-gasp | LOSi/LOBi | LCDGi | Outros exemplos |
| --- | ---: | ---: | ---: | --- |
| X15 | 179 | 177 | 6 | 12 falhas de recuperação de configuração de ONT; 1 alarme de LOS em porta óptica Ethernet |
| X17 | 40 | 34 | 4 | 3 alarmes de LOS na fibra alimentadora |
| MA5680T | 125 | 16 com descrição truncada na CLI | 21 | 2 alarmes de módulo óptico PON ausente; 2 LOFi |

Contar alarmes não equivale a contar clientes afetados: uma ONT pode ter múltiplos eventos e o estado atual precisa ser confirmado em `display ont info`. A presença de `dying-gasp` sugere perda de alimentação **naquele evento**. Consulte histórico, estado atual e recorrência antes de orientar o cliente.

## 3. Porta PON e ONTs

Foi selecionada uma porta PON com ONTs em cada equipamento: `gpon 0/1`, porta 0, nas duas MA5800; `gpon 0/9`, porta 0, na MA5680T. `display ont info summary 0`, `display ont info 0 all`, `display ont optical-info 0 all`, `display port state all` e `display port traffic 0` responderam nas três.

| OLT / porta PON amostrada | ONTs listadas | Online | Offline | Amostra online: último motivo de queda | Amostra offline |
| --- | ---: | ---: | ---: | --- | --- |
| X15 `0/1/0` | 22 | 21 | 1 | `LOSi/LOBi`, histórico; ONT online/normal/match | Offline/initial/initial, motivo `-` |
| X17 `0/1/0` | 8 | 6 | 2 | `LOSi/LOBi`, histórico; ONT online/normal/match | Offline/initial/initial, motivo `-` |
| MA5680T `0/9/0` | 12 | 4 | 8 | `dying-gasp`, histórico; ONT online/normal/match | Offline/initial/initial, motivo `-` |

Em **cada** ONT online amostrada responderam `display ont info`, `display ont optical-info`, `display ont register-info`, `display ont port state ... eth-port all`, `display ont port attribute ... eth 1`, `display ont version`, `display ont ipconfig` e `display ont capability`. Na ONT offline de cada OLT, `display ont info` e `display ont register-info` responderam, mas este último tinha apenas 11 bytes e não forneceu causa útil. A consulta óptica, versão e capacidade foram rejeitadas com `The ONT is not online`; IP config foi rejeitada por ausência de informação IP. A consulta de estado Ethernet offline respondeu na X17 e MA5680T, mas foi rejeitada na X15. Portanto, esse dado depende do firmware/ONT e não deve ser exigido para diagnosticar uma ONT offline.

`display port period-traffic 0` respondeu nas duas MA5800 e foi rejeitado na MA5680T. `display port opticstate all` **dentro da interface GPON** foi rejeitado nas três; o mesmo comando respondeu no contexto de uplink. Esse contexto faz diferença. `display ont autofind all` encontrou zero ONTs aguardando autorização nas três. A busca por SN de uma ONT existente respondeu nas três; o SN não foi publicado.

## 4. Serviço, VLAN, MAC, uplink e LACP

`display service-port all`, `display service-port port F/S/P`, `display service-port port F/S/P ont ID`, `display vlan <VLAN existente>`, `display service-port vlan <VLAN existente>`, `display mac-address port F/S/P` e `display mac-address vlan <VLAN existente>` foram consultados. A X17 inicialmente rejeitou consultas da VLAN de **exemplo**, pois ela não existia ali; as mesmas consultas responderam ao repetir com uma VLAN descoberta na própria OLT. `display mac-address service-port <INDEX>` respondeu nas duas MA5800; na MA5680T o índice escolhido não tinha registro MAC, coerente com service-port `down` naquele instante. Esse retorno não prova falha de sintaxe.

As portas de uplink responderam a `display port state all`, `display port opticstate all`, `display port ddm-info <porta>` e `display port traffic <porta>`: `mpu 0/8` porta 0 na X15, `mpu 0/9` porta 0 na X17 e `giu 0/17` porta 1 na MA5680T. A SCUN `0/7` da MA5680T também respondeu a estado e tráfego de portas.

| OLT | Agregação/LACP na leitura real |
| --- | --- |
| X15 | Grupo 1 `lacp-static`, 2 membros SELECTED e 2 STANDBY |
| X17 | Grupo 1 `lacp-static`, 2 membros SELECTED e 0 STANDBY |
| MA5680T | `display link-aggregation all` informou que não existe grupo; resumo LACP sem linha de grupo |

Para interpretar membros e investigar a porta física, siga [link-aggregation.md](link-aggregation.md). A existência de membros STANDBY não estabelece, sozinha, o motivo.

## 5. Formatos e reprodução

`txt`, `json-bruto` e `json-filtrado` foram executados pela CLI com `display version` em **cada uma das três OLTs**: nove execuções passaram. Os seis testes locais do driver e a validação estrutural da skill também passaram.

```bash
python scripts/read_olt.py --command 'display version' --format txt
python scripts/read_olt.py --command 'display board 0' --format json-bruto
python scripts/read_olt.py --command 'display cpu 0/8' --format json-filtrado
python scripts/read_olt.py --gpon 0/1 --command 'display ont info summary 0' --format txt
python scripts/read_olt.py --gpon 0/1 --command 'display ont info 0 1' --format json-filtrado
python scripts/read_olt.py --interface 'mpu 0/8' --command 'display port state all' --format txt
```

Substitua slot, PON e ONT-ID conforme `display board 0` e `display ont info <P> all`. O exemplo `display ont info 0 1` exige que essa ONT exista na porta escolhida. Os comandos de alarmes, logs, MAC, inventário e configuração salva podem produzir saídas grandes ou sensíveis; compartilhe apenas campos necessários.

O teste cobriu os **comandos** em amostras reais, não todas as portas, placas GPON ou ONTs de cada chassi. CPU/temperatura foram medidas nos slots indicados, e o diagnóstico detalhado de ONT foi feito em uma amostra online e uma offline por OLT. Isso permite verificar sintaxe, saída e diferenças de firmware sem inferir que todas as instalações de clientes foram diagnosticadas.

Uma rodada posterior, documentada em [compatibilidade-versoes.md](compatibilidade-versoes.md), repetiu 15 consultas adicionais da documentação MA56xx/MA5800 nas três versões reais e confirmou as formas corretas de memória, patch, detalhe de placa, porta PON e tráfego instantâneo de ONT. Essa rodada é adicional aos 170 registros JSON acima.

Após a revisão final, o JSON filtrado de `display board 0`, `display alarm active all` e `display lacp link-aggregation summary` foi validado novamente nas três OLTs. Retornou 10/10/14 placas e grupos LACP de 2 selected + 2 standby, 2 selected + 0 standby e nenhum grupo, respectivamente. A contagem dos alarmes ativos variou entre leituras, como esperado para uma informação em tempo real; ela não deve ser tratada como número fixo deste relatório.

## 6. Varredura posterior de todas as placas GPON

O script [audit_inventory.py](../scripts/audit_inventory.py) foi executado nas três OLTs para fechar a lacuna da amostragem por placa. Ele descobriu as placas GPON instaladas em `display board 0`, consultou `display board F/S`, CPU, memória e temperatura por slot, e entrou em cada `interface gpon F/S` para ler `display port state all`. O [JSON anonimizado](inventario-gpon-real-2026-12-15.json) registra cada placa, sem serial, MAC, IP ou ONT-ID.

| OLT | Placas GPON | ONTs configuradas | Online | Offline | `Config state: failed` | `Match state: mismatch` | Portas PON online/total |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| MA5800-X15 R021 | 6 | 4.324 | 3.491 | 833 | 12 | 0 | 96/96 |
| MA5800-X17 R019 | 6 | 724 | 510 | 214 | 0 | 0 | 76/96 |
| MA5680T R018 | 10 | 1.323 | 712 | 611 | 0 | 0 | 94/160 |

As 22 consultas de estado de portas responderam, uma por placa. As leituras indicaram módulo óptico online em 96/96 portas da X15, 96/96 da X17 e 156/160 da MA5680T; laser normal nas mesmas quantidades. Uma porta PON marcada offline ou sem módulo pode estar desabilitada ou sem uso: o resumo não a classifica automaticamente como defeito. As contagens de ONTs são instantâneas; uma ONT offline pode estar desligada, sem fibra, desativada ou em outra condição. A varredura não encontrou `mismatch` entre as 6.371 ONTs listadas naquele instante, mas o alerta foi verificado em teste local com resposta simulada.

Os casos de perfil `mismatch` e grupo LACP sem membro `SELECTED` foram verificados com respostas simuladas pelo caminho completo do driver até o JSON filtrado. Uma nova leitura real do LACP manteve 2 SELECTED/2 STANDBY na X15, 2 SELECTED/0 STANDBY na X17 e nenhum grupo na MA5680T. Uma ocorrência real desses dois estados não estava disponível nas OLTs testadas. Induzir a queda de um uplink alteraria a rede e está fora desta skill de leitura.
