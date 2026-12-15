# Sintaxe por versão: MA5680T R018 e MA5800 R019/R021

Comparei referências externas da família Huawei MA56xx/MA5800 com as **respostas das três OLTs reais** em 15/12/2026. Os firmwares lidos por `display version` foram:

| Chassi | Versão | Patch | GPON e controle usados no teste |
| --- | --- | --- | --- |
| MA5680T | `MA5600V800R018C10` | `SPH102` | GPON `0/9`, SCUN `0/7` |
| MA5800-X17 | `MA5800V100R019C11` | `SPH308` | GPON `0/1`, MPLB `0/9` |
| MA5800-X15 | `MA5800V100R021C11` | `SPH306` | GPON `0/1`, MPLA `0/8` |

Os guias externos encontrados descrevem principalmente versões **anteriores** ou a família de produtos; não encontrei uma referência pública que corresponda exatamente aos três builds e patches acima. Por isso, a coluna de compatibilidade abaixo vem dos testes nos equipamentos, não de uma suposição baseada na família.

## Formas corrigidas e resultado real

| Consulta | R018 | R019 | R021 | Contexto e observação |
| --- | --- | --- | --- | --- |
| `display mem F/S` | OK | OK | OK | `config`; substitui `display memory`, rejeitado nos testes anteriores |
| `display resource occupancy mem` | OK | OK | OK | Média de uso de memória do sistema |
| `display resource threshold mem` | OK | OK | OK | Limite configurado para sobrecarga de memória |
| `display patch all` | OK | OK | OK | Substitui `display patch-information`, rejeitado antes |
| `display board F/S` | OK | OK | OK | Detalhe da placa; pode gerar saída grande e dados de ONT |
| `display dba-profile all` | OK | OK | OK | Perfis DBA |
| `display gpon alarm-profile all` | OK | OK | OK | Perfis de alarme GPON |
| `display temperature 0` | OK | OK | OK | Temperaturas das placas do frame 0 |
| `display data sync state` | OK | OK | OK | Estado da sincronização entre controles |
| `display traffic table ip from-index 0` | OK | OK | OK | Consulta de tabela de tráfego; `display traffic-table ip` foi rejeitado |
| `display port info 0` | OK | OK | OK | Dentro de `interface gpon F/S`; porta PON 0 |
| `display port state 0` | OK | OK | OK | Dentro de GPON; estado de uma porta PON |
| `display ont autofind 0` | Vazio | Vazio | Vazio | Dentro de GPON; não havia ONTs aguardando descoberta na porta testada |
| `display ont traffic 0 <ONT-ID>` | OK | OK | OK | Dentro de GPON; taxa instantânea da ONT online amostrada |

`display ont traffic` retornou **0 kbps de subida e 0 kbps de descida** nas três amostras no instante da consulta. Isso apenas indica ausência de tráfego naquele instante; não classifica o serviço como inoperante. A memória no teste foi 75% na SCUN `0/7` e 42% na GPON `0/9` da MA5680T; 51%/44% na MPLB/GPON da X17; 67%/47% na MPLA/GPON da X15. Compare com `display resource threshold mem` e com medições ao longo do tempo antes de declarar problema.

Na MA5680T, `display mem 0/17` foi rejeitado porque a placa de uplink X2CS não suporta essa consulta. O mesmo equipamento já havia rejeitado `display cpu 0/17`; isso é uma capacidade da placa, não evidência de defeito. Para ela, `display temperature 0/17`, estado/óptica/tráfego do uplink `giu 0/17` responderam.

Uma consulta adicional, `display ont alarm-profile 0 <ONT-ID>`, respondeu `Failure: The ONT is not bound to an alarm profile` para a amostra da MA5680T. Isso informa que **essa ONT não tem perfil vinculado**; não prova erro de sintaxe nem falha do chassi.

## Como executar

```bash
python scripts/read_olt.py --command 'display version' --command 'display patch all' --format json-bruto
python scripts/read_olt.py --command 'display mem 0/7' --format json-filtrado
python scripts/read_olt.py --command 'display resource occupancy mem' --command 'display resource threshold mem' --format txt
python scripts/read_olt.py --command 'display board 0/9' --format txt
python scripts/read_olt.py --gpon 0/9 --command 'display port info 0' --command 'display port state 0' --format txt
python scripts/read_olt.py --gpon 0/9 --command 'display ont traffic 0 7' --format json-filtrado
```

Troque os slots, porta PON e ONT-ID conforme `display board 0` e `display ont info <P> all`. O JSON filtrado extrai `memory_percent`, `up_kbps` e `down_kbps`. Em `display patch all`, `board F/S` e outras saídas sem parser específico, ele retorna `data.lines`; use `json-bruto` ou TXT quando precisar da resposta integral. A saída detalhada de placa ou ONT pode conter identificadores de clientes.

## Fontes consultadas

- [Guia de comissionamento Huawei MA5600T/MA5603T/MA5608T V800R015](https://old.mtk.com.ua/files/eCatalog/Huawei/SmartAX%20MA5600T/Configuration/MA5600T%26MA5603T%26MA5608T%20V800R015C00%20Commissioning-and-Configuration-Guide%2001.pdf): contexto GPON e `display ont info P ID`.
- [Referência MA5680T de consultas básicas](https://www.langzhichina.com/huawei-ma5680t-basic-query-commands): `display board F/S`, `display port info P` e registro/óptica de ONT.
- [Exemplo MA5680T de memória por slot](https://foroisp.com/threads/1817-Comandos-de-Dianostico-de-Onus-en-OLT-Huawei): `display mem F/S`.
- [Guia Huawei de atualização MA5800](https://www.scribd.com/document/715858179/MA5800-Upgrade-Guide-CLI): `display patch all`, `display board`, CPU e tráfego de uplink.
- [Guia de serviço MA5800](https://studylib.net/doc/27199911/gpon-ftto-hsi-service-provisioning---ma5800): `display traffic table ip from-index 0` e perfis DBA.

Essas fontes ajudam a escolher comandos; a tabela de compatibilidade registra o que **respondeu nas OLTs reais**. Consulte [validacao-real.md](validacao-real.md) para a bateria anterior de 170 leituras e seus limites de amostragem.
