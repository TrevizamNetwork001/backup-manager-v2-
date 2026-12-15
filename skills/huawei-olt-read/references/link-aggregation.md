# Diagnóstico de link aggregation e LACP

Consultas `display` testadas em 15/12/2026 nas três OLTs cadastradas no Backup Manager. A agregação reúne portas físicas; `lacp-static` é o modo de negociação observado nas duas MA5800. O driver entra em `config` e executa os comandos abaixo sem entrar na interface de uplink; `--interface` é usado para consultar estado físico, DDM e tráfego da placa.

## Sequência de leitura

```bash
python scripts/read_olt.py --command 'display link-aggregation all' --format txt
python scripts/read_olt.py --command 'display lacp link-aggregation summary' --format txt
python scripts/read_olt.py --command 'display link-aggregation 0/8/0' --format txt
python scripts/read_olt.py --command 'display lacp link-aggregation verbose 1' --format txt
```

O primeiro comando descobre o *master port* e o modo. Substitua `0/8/0` pelo master retornado e o grupo `1` pelo número `Agg` do resumo. Em seguida, confira o estado físico e a potência de cada porta listada em `F/S Port List`:

```bash
python scripts/read_olt.py --interface 'mpu 0/8' --command 'display port state all' --format txt
python scripts/read_olt.py --interface 'mpu 0/8' --command 'display port ddm-info 0' --format txt
```

Na MA5680T testada, o uplink usa `--interface 'giu 0/17'`; ajuste slot e porta a partir de `display board 0` e da lista de portas. `display port traffic <porta>` ajuda a ver tráfego, mas uma amostra única não mostra tendência ou balanceamento.

## Resultado real anonimizado

| OLT | `display link-aggregation all` | Resumo LACP | `verbose 1` |
| --- | --- | --- | --- |
| MA5800-X15, R021 | 1 grupo, master `0/8/0`, 4 portas, `lacp-static` | Agg 1: **2 SELECTED, 2 STANDBY** | `0/8/0` e `0/9/0` SELECTED/C&D; `0/8/1` e `0/9/1` STANDBY/Non-C&D |
| MA5800-X17, R019 | 1 grupo, master `0/9/0`, 2 portas, `lacp-static` | Agg 1: **2 SELECTED, 0 STANDBY** | `0/9/0` e `0/10/0` SELECTED/C&D |
| MA5680T, R018 | `Failure: Link aggregation does not exist` | Sem linha de grupo | `Failure: The LACP aggregation group does not exist` |

Na MA5800-X15, o resumo mostrou `Select 2`, `Standby 2`, `Load YES`, `Backup NO`; na MA5800-X17, `Select 2`, `Standby 0`, `Load YES`, `Backup NO`. O `display link-aggregation <master>` listou exatamente as portas acima. `STANDBY/Non-C&D` indica membro que não encaminha no momento; verifique estado da porta, módulo óptico, potência, fibra e configuração LACP no equipamento vizinho antes de atribuir a causa. A existência de membros STANDBY não prova defeito sozinha. Na MA5680T testada **não havia agregação configurada**; esse erro não significa que o firmware não suporta LACP.

O código de alerta `lacp_no_selected_members` foi validado pelo caminho completo do driver com uma resposta simulada contendo `Select 0`. Em uma nova consulta real, a X15 continuou com 2 SELECTED/2 STANDBY e a X17 com 2 SELECTED/0 STANDBY; a MA5680T permaneceu sem grupo. Nenhuma agregação real apresentou zero membros selecionados. Não interrompa um membro de uplink apenas para produzir esse alerta.

## Alertas operacionais

| Achado | Verificação seguinte |
| --- | --- |
| `Select` menor que o número de membros esperado | `verbose <Agg>` identifica quais estão STANDBY; confira estado físico e DDM de cada porta |
| Porta física `down` | Verifique módulo, fibra e porta remota; consulte alarmes ativos |
| Porta física `up`, porém STANDBY/Non-C&D | Confira negociação LACP e parâmetros do grupo no par remoto |
| Grupo ausente | Confirme `display link-aggregation all` e inventário de uplinks; não suponha falha de LACP |
| Tráfego só em um membro | Colete contadores em dois instantes e avalie política de distribuição antes de concluir falha |

O JSON filtrado de `display lacp link-aggregation summary` devolve `data.groups` com `id`, `selected` e `standby`, sem o MAC do parceiro, e `data.alerts` para grupo sem membros selecionados ou com membros standby. O primeiro caso é aviso; standby é informação que exige verificação física e do par remoto. Para `verbose` e outras saídas sem parser específico, o JSON filtrado devolve `data.lines`; use `json-bruto` para a resposta completa. A saída bruta pode conter o MAC do parceiro LACP.

Referências de sintaxe: [guia MA5600/MA5603T](https://disnetern.ru/wp-content/uploads/2016/11/MA5600TMA5603T-V800R011C00-Commissioning-and-Configuration-Guide-04.pdf) e [exemplo MA5800](https://iatecnologia.net/configurando-agregacao-de-link-olt-huawei-ma5800-e-no-switch-huawei/). Os estados e números acima vieram das leituras reais, não desses exemplos.
