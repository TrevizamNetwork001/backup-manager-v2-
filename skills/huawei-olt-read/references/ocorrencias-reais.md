# Ocorrências reais usadas para validar os alertas de ONT

Em 15/12/2026, li `display alarm active all` nas três OLTs e usei somente o endereço interno F/S/P/ONT-ID de alguns alarmes para executar `display ont info <P> <ONT-ID>`. Não provoquei quedas. Os identificadores de clientes, SN, MAC, IP, horários e F/S/P/ONT-ID das amostras foram omitidos deste relatório. Cada linha abaixo é uma ONT amostrada, não a contagem de clientes em falha na OLT.

| OLT | Categoria do alarme | `Run state` | `Config state` | `Last down cause` | Alerta do JSON filtrado |
| --- | --- | --- | --- | --- | --- |
| MA5800-X15 R021 | dying-gasp | offline | initial | `dying-gasp` | `power_loss` |
| MA5800-X15 R021 | perda óptica da distribuição | offline | initial | `LOSi/LOBi` | `optical_loss` |
| MA5800-X15 R021 | falha de recuperação de configuração | online | failed | `LOSi/LOBi` histórico | `config_not_normal` e `historical_optical_loss` |
| MA5800-X17 R019 | dying-gasp | offline | initial | `dying-gasp` | `power_loss` |
| MA5800-X17 R019 | perda óptica da distribuição | offline | initial | `LOSi/LOBi` | `optical_loss` |
| MA5680T R018 | dying-gasp | offline | initial | `dying-gasp` | `power_loss` |
| MA5680T R018 | perda óptica da distribuição | offline | initial | `LOSi/LOBi` | `optical_loss` |
| MA5680T R018 | alarme de recuperação de configuração | offline | initial | `SFi` | `signal_fail` |

Na X17 não havia alarme dessa categoria de recuperação de configuração na consulta; isso não demonstra que a falha nunca ocorra nesse firmware. Na MA5680T, o alarme de recuperação e o `SFi` estavam associados à mesma ONT, mas `Config state` apareceu `initial` por ela estar offline. **Não atribuí a queda ao perfil** sem confirmação. Na X15, `Config state: failed` apareceu em ONT online e justificou o aviso de configuração.

## Como interpretar e confirmar

1. `dying-gasp` indica que a ONT sinalizou perda de alimentação. Verifique recorrência em `display ont register-info <P> <ONT-ID>` e confirme fonte/tomada/energia no local. A leitura da OLT, sozinha, não diferencia fonte defeituosa de falta de energia externa.
2. `LOSi/LOBi` indica que a OLT não recebeu o sinal óptico esperado da ONT. Consulte estado da PON e histórico, e verifique fibra, conectores, splitter e potência quando a ONT estiver online.
3. `SFi` é *signal fail* da ONT segundo a [referência de alarmes Huawei](https://info.support.huawei.com/network/ptmngsys/Web/tsrev_access/en/content/access/20_gpononu_frequently_goes_online_and_offline/trouble_510802.html). Consulte histórico e caminho óptico; o código não identifica sozinho o componente físico defeituoso.
4. `Config state: failed` requer análise do perfil/capacidade e da falha de recuperação. `display ont capability <P> <ONT-ID>` respondeu para ONT online nos testes. O [guia Huawei de comissionamento MA56xx](https://old.mtk.com.ua/files/eCatalog/Huawei/SmartAX%20MA5600T/Configuration/MA5600T%26MA5603T%26MA5608T%20V800R015C00%20Commissioning-and-Configuration-Guide%2001.pdf) menciona `display ont failed-configuration` no modo `diagnose`, mas esse comando **não foi validado** nesta skill de leitura em `config`.

`Last down cause` continua sendo um campo histórico. Em ONT online, um `LOSi/LOBi` anterior gera alerta informativo, enquanto `Config state: failed` gera aviso de problema atual. Em ONT offline com causa `-`, a skill mantém `offline_unknown_cause`; ela não adivinha a origem da queda.

## Limite desta validação

Os quatro alertas acima foram observados em ONTs reais. `profile_mismatch` permanece sem amostra real, pois não encontrei uma ONT online com `Match state` diferente de `match` nesta rodada. LACP com todos os membros sem seleção também não apareceu; o parser desse caso foi testado localmente, mas não em uma falha real de grupo.
