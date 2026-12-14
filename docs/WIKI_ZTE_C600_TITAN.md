# Backup FTP de OLTs ZTE C600 e Titan

Esta página reúne o que foi observado na C600 e em OLTs Titan. Há evidência de envio FTP na C600 e de ajuste de fuso em uma Titan, mas o procedimento completo de agendamento não foi homologado para todos os firmwares dessas linhas. Para a C650, use o [guia específico da C650](WIKI_ZTE_C650.md). Para C320/C350/C350M, use o [guia C3xx](ZTE_OLT_FTP.md); os comandos de agendamento são diferentes.

## Preparar no Backup Manager

Cadastre o modelo real como **ZTE / OLT**, crie uma conta FTP Backup própria, associe uma política ZTE `ftp_push/config/manual` ativa e libere no painel o IPv4 de origem visto após NAT. A OLT controla o horário do envio; o campo **manual** da política não agenda a OLT. Consulte host, usuário e senha na conta FTP, sem copiá-los para documentação ou capturas.

## Conferir a CLI antes de configurar

Na CLI da C600/Titan, verifique a ajuda do firmware e o estado atual antes de usar comandos de outra linha:

```text
ZXAN#show clock
ZXAN#show running-config oam
ZXAN#show auto-write
ZXAN#show startrun-backup history
```

O ajuste `clock timezone BRT -3` foi confirmado em uma Titan. Numa C600 testada, `clock set ?` mostrou a forma `HH:MM:SS MM-DD-YYYY`; a C320 usa outra sintaxe. Alterar o fuso pode também mudar a hora exibida. Compare `show clock` com uma referência confiável antes de ajustar o relógio ou escolher o horário diário.

Na linha C6xx/Titan, `startrun backup-to` define o destino FTP e `auto-write everyday` define o horário de gravação automática nos firmwares observados. Use `?` para confirmar parâmetros e opções no modelo real. Não suponha que gravação local e transferência FTP possam ser agendadas em horários independentes: o histórico de `show auto-write` mostra execuções passadas, não um segundo agendamento.

## Validar

Faça um envio de teste com a sintaxe confirmada na própria OLT. Confira o resultado da transferência em `show startrun-backup history` e, no Backup Manager, novo recibo **Armazenado**, execução **Concluída** e artefato íntegro. Observe outro recebimento no horário configurado antes de considerar a agenda validada. Um envio manual ou um `write` fora do horário não comprova o ciclo diário.
