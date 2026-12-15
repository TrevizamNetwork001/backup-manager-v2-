# Diagnóstico de ONT de cliente: sequência e evidência real

Consultas somente de leitura, testadas em 15/12/2026 nas OLTs cadastradas no Backup Manager. Os exemplos abaixo omitem serial, usuário, IP, descrição e horários de clientes. `display ont info` mostra o **último** motivo de queda; se `Run state` estiver `online`, esse motivo é histórico, não uma falha atual.

## 1. Localize a ONT

Se tiver o SN, execute fora da interface GPON:

```bash
python scripts/read_olt.py --command 'display ont info by-sn <SN>' --format json-filtrado
```

Anote F/S/P e ONT-ID. Se tiver apenas a porta, faça `display ont info <P> all` em `--gpon <F>/<S>` e identifique a linha da ONT. O comando de busca por SN respondeu nas MA5800-X15 e MA5680T testadas. Não publique a saída bruta de inventário de clientes.

## 2. Verifique estado e última queda

```bash
python scripts/read_olt.py --gpon 0/1 --command 'display ont info 0 7' --format json-filtrado
```

Troque `0/1`, porta `0` e ID `7` pelos dados reais. `data.fields` traz `run_state`, `config_state`, `match_state` e `last_down_cause`; `data.alerts` explica a evidência e indica a próxima consulta. O texto `next_command` contém `<P>` e `<ONT-ID>` como marcadores; substitua antes de executar. Em `json-bruto` ou `txt`, veja a resposta integral.

Evidência anonimizada da MA5680T, amostra online:

```text
Run state          : online
Config state       : normal
Match state        : match
ONT distance(m)    : 2224
Last down cause    : dying-gasp
```

O histórico de registro confirmou `DownCause: ONT dying-gasp`. A ONT estava **online** durante o teste; isso indica provável interrupção anterior de alimentação, sem demonstrar falha elétrica atual. Verifique a recorrência em `display ont register-info <P> <ONT-ID>` e, se continuar caindo, confirme fonte, tomada e energia no local com o cliente.

Evidência anonimizada da MA5800-X15, outra ONT online:

```text
Run state          : online
Config state       : normal
Match state        : match
ONT distance(m)    : 2586
Last down cause    : LOSi/LOBi
```

O histórico confirmou `DownCause: ONT LOSi/LOBi alarm`. É indício de perda de sinal óptico **anterior**. Consulte o histórico e a potência atual antes de concluir que há falha ativa na fibra.

Nas amostras offline das duas OLTs, a resposta foi `Run state: offline`, `Config state: initial` e `Last down cause: -`. A causa ficou **indeterminada**. O comando óptico respondeu `Failure: The ONT is not online`; registro retornou sem histórico útil. Não atribua `dying-gasp` ou LOS a uma ONT que não forneceu essa evidência.

## 3. Escolha a próxima leitura pela evidência

| Evidência | Interpretação prudente | Próxima leitura |
| --- | --- | --- |
| `offline` e `dying-gasp` | Provável perda de alimentação da ONT | `display ont register-info <P> <ONT-ID>`; confirmar fonte e energia no local |
| `online` e último motivo `dying-gasp` | Queda elétrica histórica; ONT recuperada | Histórico de registro para frequência das quedas |
| `offline` e `LOSi/LOBi` | Possível perda óptica | Histórico, estado da PON e inspeção de fibra/conectores |
| `offline` e `SFi` | Falha de sinal da ONT; causa física específica ainda precisa ser localizada | Histórico de registro, estado PON e caminho óptico |
| `online` e último motivo `LOSi/LOBi` | Falha óptica histórica | Potência atual e histórico de registro |
| `offline` e causa `-` | Motivo não demonstrado | Histórico, alarmes ativos e estado da PON; manter causa indeterminada |
| `online` com `Config state` diferente de `normal` ou `Match state` diferente de `match` | Possível problema de provisionamento ou perfil | `display ont capability <P> <ONT-ID>`, versão e serviço associado |
| `online` e nenhuma porta Ethernet `up` | Pode ser uso só de Wi-Fi ou porta de cliente desligada | Confirmar topologia do cliente antes de classificar como falha |

Para **motivos de queda**, `data.alerts[].severity` usa `warning` quando a ONT está offline e `info` quando mostra apenas a última queda de uma ONT online. `Config state: failed` ou perfil sem correspondência em ONT online gera `warning`. Cada alerta é uma hipótese operacional baseada na resposta da OLT, não diagnóstico definitivo da instalação do cliente.

Além das amostras iniciais desta página, uma revisão dos alarmes ativos encontrou **ONTs realmente offline** com `Last down cause: dying-gasp` e `LOSi/LOBi` nas três OLTs. Na MA5680T apareceu também `SFi`, identificado pela [documentação de alarmes da Huawei](https://info.support.huawei.com/network/ptmngsys/Web/tsrev_access/en/content/access/20_gpononu_frequently_goes_online_and_offline/trouble_510802.html) como falha de sinal da ONT. O driver emitiu `power_loss`, `optical_loss` e `signal_fail`, respectivamente. Veja [ocorrencias-reais.md](ocorrencias-reais.md) para a evidência anonimizada.

## 4. Sinal, serviços e portas

Na MA5800-X15, a ONT online apresentou ONT RX `-20.65 dBm`, ONT TX `2.51 dBm` e OLT RX da ONT `-22.32 dBm`. Na MA5680T, outra ONT online apresentou `-20.81 dBm`, `1.61 dBm` e `-23.28 dBm`, respectivamente. Valores isolados não definem defeito: compare limites do módulo, baseline e histórico da mesma porta.

```bash
python scripts/read_olt.py --gpon 0/1 --command 'display ont optical-info 0 7' --format txt
python scripts/read_olt.py --gpon 0/1 --command 'display ont register-info 0 7' --format txt
python scripts/read_olt.py --gpon 0/1 --command 'display ont port state 0 7 eth-port all' --format txt
python scripts/read_olt.py --command 'display service-port port 0/1/0 ont 7' --format txt
```

As quatro consultas acima responderam para a ONT online testada em ambas as famílias, com F/S/P e ID ajustados. Também responderam `display ont version`, `display ont ipconfig` e `display ont capability` na ONT online. Na amostra offline, óptica, versão e capacidade foram rejeitadas, como esperado para consulta que depende da ONT. `display ont alarm <P> <ID>`, `display ont gemport <P> <ID>` e `display ont gemport statistics <P> <ID>` foram rejeitados **nessa sintaxe** em ambas as OLTs testadas; não os trate como cobertura validada. Use `display alarm active all` para alarmes da OLT.

## 5. Registrar um atendimento

Guarde modelo/versão da OLT, F/S/P e ONT-ID em sistema privado; data e hora; `Run state`; motivo de última queda com indicação de que é histórico ou atual; potência quando disponível; histórico de registro; estado do serviço e resultado de cada comando. Ao compartilhar diagnóstico em GitHub ou tickets externos, remova SN, IP, MAC, descrição, usuário e horários que identifiquem clientes.
