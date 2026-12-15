---
name: huawei-ne-read
description: Diagnosticar roteadores Huawei NE8000 via SSH com consultas display de somente leitura. Use para versão, CPU, memória, alarmes, interfaces, BGP, OSPF, MPLS, VPN, pools, rotas e LLDP.
---

# Diagnóstico Huawei NE de somente leitura

Use [scripts/read_ne.py](scripts/read_ne.py) com as consultas do [catálogo](references/commands.md). Comece por `version`, `device`, `cpu`, `memory` e `alarms`; escolha depois BGP, OSPF, MPLS, VPN, interfaces ou rotas conforme o sintoma. `routes` pode produzir milhares de linhas: execute-a somente quando necessária e revise a saída antes de compartilhar.

O leitor aceita apenas os comandos `display` cadastrados e verifica a chave SSH aprovada. `screen-length 0 temporary` afeta apenas a sessão. O código não executa comandos de configuração, `commit`, `save` ou `reboot`. A [skill de origem](https://github.com/clfigueiredo/hermes-infra-skills/tree/main/.hermes/skills/forumtelecom/huawei-ne-ops) inclui operações de escrita; elas não fazem parte deste leitor.

`json-filtrado` extrai versão, CPU e memória quando reconhece o formato; demais consultas retornam `data.lines`. `json-bruto` preserva a resposta em `results[].output`; `txt` imprime texto. Consulte o [README](README.md) para instalar, usar, testar e extrair o leitor. A [validação real](references/validacao-real.md) registra o que foi observado nos NE8000 testados; aceitação de um comando não prova que o serviço está configurado ou saudável.
