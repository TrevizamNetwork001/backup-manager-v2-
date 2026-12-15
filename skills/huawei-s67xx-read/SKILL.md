---
name: huawei-s67xx-read
description: Diagnosticar switches Huawei S6720/S6730/S67xx por SSH com comandos display de somente leitura e saída TXT, JSON bruto ou filtrado. Use para saúde, portas, VLAN, Eth-Trunk, STP, stack, LLDP e segurança L2; não se aplica a OLTs MA/EA ou roteadores NE.
---

# Diagnóstico Huawei S67xx de somente leitura

Use [scripts/read_switch.py](scripts/read_switch.py) com os nomes de consulta do [catálogo](references/commands.md). Identifique primeiro versão, placa, CPU, memória, alarmes e interfaces. Depois escolha consultas para VLAN, Eth-Trunk, STP, stack, LLDP ou segurança L2 conforme o sintoma. `--interface`, `--trunk` e `--vlan` exigem identificadores explícitos; descubra-os nas consultas gerais antes de detalhar uma porta ou grupo.

O driver aceita apenas comandos `display` cadastrados. Ele abre um shell SSH com chave de host aprovada e executa `screen-length 0 temporary` apenas para a sessão. Não executa `system-view`, `save`, `reboot`, configuração de VLAN/porta/ACL, backup ou upgrade. A [skill de origem](https://github.com/clfigueiredo/hermes-infra-skills/tree/main/.hermes/skills/forumtelecom/huawei-s67xx-switch-ops) contém exemplos de alterações; não os execute por este utilitário.

`json-filtrado` extrai versão, CPU e memória quando reconhece o formato; outras consultas retornam `data.lines`. `json-bruto` mantém a resposta em `results[].output`, e `txt` imprime somente texto. Interfaces, VLANs, LLDP, rotas e políticas podem revelar topologia e dados de clientes. Compartilhe apenas os campos necessários.

Consulte o [README](README.md) para instalar, confirmar a chave SSH, usar, testar e extrair o leitor. Leia a [validação real](references/validacao-real.md) antes de afirmar que um comando funciona em determinado firmware: a bateria cobre um S6730-H48X6C em V200R019C10SPC500, sem falhas físicas simuladas. Comando aceito não comprova que a função está configurada ou saudável.
