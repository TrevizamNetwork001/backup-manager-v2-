# Auditoria dos comandos da skill Hermes

Fonte comparada: [olt-huawei-ops](https://github.com/clfigueiredo/hermes-infra-skills/tree/main/.hermes/skills/forumtelecom/olt-huawei-ops), incluindo `SKILL.md`, `references/troubleshooting-ont.md` e `references/provisionamento.txt`, consultados em 15/12/2026. Testes somente de leitura nas OLTs cadastradas no Backup Manager: MA5800-X15 (R021), MA5800-X17 (R019) e MA5680T (R018). A matriz ampliada abaixo foi executada na X15 e MA5680T; os testes anteriores de sistema, uplink e LACP também cobrem a X17. Nenhuma configuração foi alterada. Valores de cliente, MAC, SN, IP, descrições e conteúdo de configuração não foram publicados.

`Respondeu` significa que a CLI aceitou a consulta e devolveu saída; não significa que havia um evento, MAC ou ONT. `Rejeitado` significa erro da CLI no firmware e contexto testados. Os exemplos da fonte misturam comandos de modos diferentes; a sintaxe válida de ONT foi testada dentro de `interface gpon F/S`, com `display ont ... P ID`.

## Sistema e inventário

| Comando da fonte | X15 | MA5680T | Resultado ou forma validada |
| --- | --- | --- | --- |
| `display version`, `display board 0`, `display sysuptime` | Respondeu | Respondeu | Também testados na X17 |
| `display cpu` | Rejeitado sem parâmetro | Rejeitado sem parâmetro | `display cpu F/S` respondeu nas três OLTs |
| `display memory` | Rejeitado | Rejeitado | `display memory F/S` também rejeitado; a forma correta `display mem F/S` respondeu nas três versões, veja [compatibilidade-versoes.md](compatibilidade-versoes.md) |
| `display patch-information` | Rejeitado | Rejeitado | `display patch all` respondeu nas três versões; `display version` também forneceu versão e patch |
| `display alarm active`, `display alarm history` | Incompleto | Incompleto | Acrescentar `all`; ambos responderam nas três OLTs |
| `display log` | Incompleto | Incompleto | `display log all` respondeu em ambas, com saída grande |
| `display saved-configuration` | Respondeu, ~1,48 MB | Respondeu, ~0,43 MB | Saída sensível; não publicada e não incluída em relatórios de clientes |
| `display ont-lineprofile gpon all` | Respondeu | Respondeu | Leitura de perfis |
| `display ont-srvprofile gpon all` | Respondeu | Respondeu | Leitura de perfis |
| `display traffic-table ip` | Rejeitado | Rejeitado | `display traffic table ip from-index 0` respondeu nas três versões, veja [compatibilidade-versoes.md](compatibilidade-versoes.md) |

## ONT e PON

| Comando ou padrão da fonte | X15 | MA5680T | Resultado ou forma validada |
| --- | --- | --- | --- |
| `display ont autofind all` | Respondeu sem ONTs descobertas | Respondeu sem ONTs descobertas | Driver representa a condição vazia em JSON |
| `display ont autofind slot F/S` | Rejeitado | Rejeitado | A CLI retornou `% Unknown command` |
| `display ont info by-sn <SN>` | Respondeu | Respondeu | Testado com SN de ONT existente; SN omitido daqui |
| `display ont info 0 1 0 1` e variantes F/S/P/ID da fonte | Rejeitado | Rejeitado | Dentro de `interface gpon F/S`, usar `display ont info P ID` |
| `display ont info S P ID` | Rejeitado: parâmetros demais | Rejeitado: parâmetros demais | Também exige só `P ID` dentro de GPON |
| `display ont info summary 0/1` | Rejeitado | Rejeitado | Dentro de GPON, `display ont info summary P` respondeu |
| `display ont info summary F/S \| include offline` | Rejeitado: erro de parâmetro | Rejeitado: erro de parâmetro | Leia `display ont info summary P` e filtre o resultado na ferramenta; o driver não aceita pipe |
| `display ont info P all` | Respondeu | Respondeu | Inventário da porta; contém dados de clientes |
| `display ont optical-info 0 1 0 1` e variantes F/S/P/ID | Rejeitado: parâmetros demais | Rejeitado: parâmetros demais | Dentro de GPON, `display ont optical-info P ID` respondeu para ONT online |
| `display ont optical-info P all` | Respondeu | Respondeu | Potência das ONTs da porta |
| `display ont version P ID` | Respondeu na ONT online | Respondeu na ONT online | Forma curta dentro da interface GPON |
| `display ont version F S P ID` | Rejeitado: parâmetros demais | Rejeitado: parâmetros demais | Use a forma curta `P ID` |
| `display ont port state 0 1 0 1 eth-port all` | Rejeitado | Rejeitado | Dentro de GPON, `display ont port state P ID eth-port all` respondeu |
| `display ont wan-info F/S P ID` | Rejeitado | Rejeitado | Não usar como consulta validada |
| `display ont event F S P ID` | Rejeitado | Rejeitado | `display ont register-info P ID` respondeu e trouxe histórico de queda |
| `display ont alarm-information S P ID` | Rejeitado | Rejeitado | `display alarm active all` respondeu para alarmes da OLT |
| `display ont register-info F S P ID` | Rejeitado: parâmetros demais | Rejeitado: parâmetros demais | Dentro de GPON, `display ont register-info P ID` respondeu |
| `display ont port attribute P ID eth 1` | Respondeu | Respondeu | Testado com ONT online |
| `display port info S/P` | Rejeitado | Rejeitado | Sintaxe da fonte não validada no modo testado |

A amostra online da X15 tinha `Last down cause: LOSi/LOBi`; a da MA5680T tinha `Last down cause: dying-gasp`. Eram **quedas históricas**, pois ambas estavam online. As amostras offline tinham `Last down cause: -`; a causa não foi identificada. Consulte [diagnostico-onu.md](diagnostico-onu.md) para a sequência completa e as potências anonimizadas.

## Serviço, VLAN, MAC e uplink

| Comando da fonte | X15 | MA5680T | Observação |
| --- | --- | --- | --- |
| `display service-port all` | Respondeu, ~347 KB | Respondeu, ~107 KB | Lista grande; não publique a saída bruta |
| `display service-port port F/S/P` | Respondeu | Respondeu | Portas reais `0/1/0` e `0/9/0` |
| `display service-port vlan <VLAN>` | Respondeu | Respondeu | VLAN existente em cada OLT |
| `display mac-address port F/S/P` | Respondeu | Respondeu | Contém MACs de clientes |
| `display mac-address vlan <VLAN>` | Respondeu | Respondeu | VLAN existente em cada OLT |
| `display mac-address service-port <INDEX>` | Respondeu | Sem registro MAC no índice testado | O índice da MA5680T estava `down`; ausência de MAC não é erro de sintaxe |
| `display port traffic <P>` | Respondeu | Respondeu | Testado em interfaces de uplink e GPON conforme o contexto |

Estado físico, DDM e tráfego de uplink foram testados nas duas MA5800 e na MA5680T; agregação e LACP foram testados nas três. Veja [commands.md](commands.md) e [link-aggregation.md](link-aggregation.md).

## Limites da validação

A fonte também contém `ont add`, `ont reset`, `ont reboot`, criação/remoção de `service-port`, VLAN, perfis, usuário, SSH, SNMP, `save`, `backup data to ftp`, `reboot` e outros comandos que mudam estado ou enviam dados. Eles **não foram executados**: este driver e esta skill cobrem apenas leitura. A presença desses exemplos na fonte não prova que são seguros, compatíveis ou testados nos três firmwares.

Após os testes, o driver foi corrigido para tratar `% Too many parameters` e `The required ONT does not exist` como erro de consulta, em vez de sucesso. Uma resposta `Failure: There is not any MAC address record` também é erro da consulta concreta; pode significar tabela vazia para o índice escolhido. O driver não inventa um diagnóstico para essa condição.
