# Consultas de leitura encontradas na ERtech

As páginas da ERtech misturam consultas `display` com comandos de configuração. Esta referência reúne apenas as leituras úteis para o driver e registra o resultado dos testes de 15/12/2026 nas OLTs cadastradas. Substitua frame, slot, porta PON e ONT-ID pelos valores descobertos em `display board 0` e `display ont info`.

## Sistema e gerência

| Comando | MA5800-X15 | MA5680T | Uso |
| --- | --- | --- | --- |
| `display autosave configuration` | Respondeu | Respondeu | Conferir auto save |
| `display ntp-service status` | Respondeu | Respondeu | Conferir sincronismo NTP |
| `display time` | Respondeu | Respondeu | Conferir relógio da OLT |
| `display syslog priority` | Respondeu | Respondeu | Conferir prioridade de logs |
| `display vlan <ID>` | VLAN 1000 ausente | VLAN 1000 respondeu | Conferir VLAN existente; a resposta pode ser grande |
| `display power detail 0` | Rejeitado | Rejeitado | A sintaxe da página não funcionou nesses firmwares |
| `display auto-backup period configuration` | Rejeitado | Rejeitado | A sintaxe da página não funcionou nesses firmwares |

Para comandos que mostram configuração de FTP, SNMP, usuários ou logs, a saída pode conter dados de acesso. Consulte o mínimo necessário e evite compartilhar o JSON bruto.

## GPON e ONT

Os comandos abaixo foram executados dentro de `--gpon <frame>/<slot>` com uma ONT online na porta PON 0. Ambos os modelos responderam, exceto onde indicado.

| Comando | Resultado |
| --- | --- |
| `display ont info summary 0` | Resumo de ONTs da porta |
| `display ont info 0 all` | Inventário da porta |
| `display ont register-info 0 <ONT-ID>` | Registro e desconexões da ONT |
| `display ont ipconfig 0 <ONT-ID>` | Informações IP da ONT |
| `display ont version 0 <ONT-ID>` | Versão da ONT |
| `display port traffic 0` | Tráfego da porta PON |
| `display port period-traffic 0` | Respondeu na MA5800-X15; rejeitado na MA5680T |

O comando `display ont autofind all` já foi testado. Quando não há ONTs descobertas, a CLI retorna uma mensagem `Failure`; o driver reconhece essa mensagem como uma lista vazia no JSON filtrado. A saída normal de auto-find pode incluir um campo `Password` da ONT: trate a resposta bruta como sensível.

## Uplink e VLAN

Dentro de `--interface 'mpu 0/8'` na MA5800-X15 ou `--interface 'giu 0/17'` na MA5680T, `display port opticstate all` respondeu. Os comandos `display port state all`, `display port ddm-info <porta>` e `display port traffic <porta>` constam do [catálogo principal](commands.md) e também foram validados.

`display port vlan <F/S/P>` foi rejeitado no contexto de interface testado. Confira a sintaxe com a ajuda do firmware antes de incluí-lo em um roteiro automático. O mesmo vale para exemplos das páginas com `display interface gpon ...` ou filtros `| include`: a sintaxe apresentada não foi validada neste driver.

## Fontes

- [Configuração inicial](https://ertechnol.com.br/pt/olt/huawei/configuracao-inicial)
- [Troubleshooting e sinal](https://ertechnol.com.br/pt/olt/huawei/troubleshooting)
- [GPON e ONTs](https://ertechnol.com.br/pt/olt/huawei/gpon-ont)
- [Interfaces e VLANs](https://ertechnol.com.br/pt/olt/huawei/interface-vlan)
- [Gerência do device](https://ertechnol.com.br/pt/olt/huawei/device)

O [guia de backup da Tektaxis](https://tektaxis.com.br/en/backup/huawei/) foi enviado como referência, mas a página não estava acessível durante esta revisão. O driver desta pasta executa consultas `display`; procedimentos de backup, restore e configuração exigem outro fluxo operacional.
