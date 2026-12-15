---
name: mikrotik-read
description: Diagnosticar MikroTik RouterOS 6 e 7 por SSH com consultas de somente leitura e saída TXT, JSON bruto ou JSON filtrado. Use para saúde, interfaces, bonding/LACP, rotas, BGP, OSPF, firewall, PPP, logs e inventário.
---

# Diagnóstico MikroTik de somente leitura

Use `scripts/read_mikrotik.py` e o catálogo em [references/commands.md](references/commands.md). Identifique primeiro `system`, `board`, `health` e `clock`. A versão lida de `/system resource print` seleciona `bgp` e `ospf` apropriados. Para LACP, leia `bonding`, `bonding-count`, `bonding-monitor-0` quando suportado e `ethernet-monitor`; compare `active-ports`, `inactive-ports`, estado físico e parceiro remoto antes de concluir causa. O RouterOS 6.45.7 testado tem bond 802.3ad, mas rejeita `bonding monitor`; use configuração, flags e estado físico. Um bonding ausente ou uma tabela vazia não prova falha. Para CGNAT, consulte `connection-tracking`, contagens de conexões/regras NAT, `cpu-profile` e `interface-stats`; compare capacidade e uso sem atribuir saturação a uma fotografia isolada.

O driver aceita somente nomes de consulta cadastrados. Não execute os exemplos de mudança de configuração presentes na skill externa. `/export`, `follow`, `fetch`, `ping`, `traceroute`, `set`, `add`, `remove`, `disable`, `enable`, `reboot`, `backup save` e `file=` ficam fora deste utilitário. Não tente adivinhar sintaxe de firmware: um erro de CLI é relatado como falha.

Consulte [README.md](README.md) para instalação, credenciais e integração Python e [WIKI.md](WIKI.md) para roteiros de diagnóstico baseados também na documentação oficial da MikroTik. Consulte [references/validacao-real.md](references/validacao-real.md) antes de afirmar que um comando foi validado em produção. As leituras reais cobrem cinco CCR1036, RouterOS 6.45.7, 6.49.23, 7.18 e 7.23.8; o BORDA-GIL apresentou duas sessões BGP estabelecidas. O MK-POP-VARAN tem bond LACP `802.3ad`; o LIDNET-BORDA usa `balance-rr`, sem LACP. Hotspot e wireless não foram observados em operação.

`json-bruto` preserva a saída textual em `results[].output`. `json-filtrado` transforma pares `chave: valor` e contagens; em outras tabelas preserva linhas em `results[].data.lines`. `txt` imprime as saídas originais. Essas saídas podem conter IPs, nomes de clientes, serial, logs ou detalhes de configuração. Remova identificadores antes de compartilhar.

Fontes: [skill MikroTik fornecida](https://github.com/clfigueiredo/hermes-infra-skills/tree/main/.hermes/skills/forumtelecom/mikrotik-ops), [CLI RouterOS](https://help.mikrotik.com/docs/spaces/ROS/pages/328134/Command%2BLine%2BInterface), [SSH RouterOS](https://help.mikrotik.com/docs/spaces/ROS/pages/132350014/SSH).
