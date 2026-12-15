---
name: mikrotik-read
description: Diagnosticar MikroTik RouterOS 6 e 7 por SSH com consultas de somente leitura e saída TXT, JSON bruto ou JSON filtrado. Use para saúde, interfaces, bonding/LACP, rotas, BGP, OSPF, firewall, PPP, logs e inventário.
---

# Diagnóstico MikroTik de somente leitura

Use `scripts/read_mikrotik.py` e o catálogo em [references/commands.md](references/commands.md). Identifique primeiro `system`, `board`, `health` e `clock`. A versão lida de `/system resource print` seleciona `bgp` e `ospf` apropriados. Para LACP, leia `bonding`, `bonding-count`, `bonding-monitor-0` no RouterOS 7 e `ethernet-monitor`; compare `active-ports`, `inactive-ports`, estado físico e parceiro remoto antes de concluir causa. Um bonding ausente ou uma tabela vazia não prova falha.

O driver aceita somente nomes de consulta cadastrados. Não execute os exemplos de mudança de configuração presentes na skill externa. `/export`, `follow`, `fetch`, `ping`, `traceroute`, `set`, `add`, `remove`, `disable`, `enable`, `reboot`, `backup save` e `file=` ficam fora deste utilitário. Não tente adivinhar sintaxe de firmware: um erro de CLI é relatado como falha.

Consulte [README.md](README.md) para instalação, credenciais e integração Python. Consulte [references/validacao-real.md](references/validacao-real.md) antes de afirmar que um comando foi validado em produção. As leituras reais cobrem dois CCR1036, RouterOS 6.45.7 e 7.23.8; BGP com sessão ativa, Hotspot e wireless não foram observados.

`json-bruto` preserva a saída textual em `results[].output`. `json-filtrado` transforma pares `chave: valor` e contagens; em outras tabelas preserva linhas em `results[].data.lines`. `txt` imprime as saídas originais. Essas saídas podem conter IPs, nomes de clientes, serial, logs ou detalhes de configuração. Remova identificadores antes de compartilhar.

Fontes: [skill MikroTik fornecida](https://github.com/clfigueiredo/hermes-infra-skills/tree/main/.hermes/skills/forumtelecom/mikrotik-ops), [CLI RouterOS](https://help.mikrotik.com/docs/spaces/ROS/pages/328134/Command%2BLine%2BInterface), [SSH RouterOS](https://help.mikrotik.com/docs/spaces/ROS/pages/132350014/SSH).
