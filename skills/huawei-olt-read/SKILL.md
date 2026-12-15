---
name: huawei-olt-read
description: Consultar OLTs Huawei MA5600/MA5800 por SSH com comandos display e devolver texto ou JSON. Use para leituras sob demanda, sem alterar configuração.
---

# Leitura de OLT Huawei

Use `scripts/read_olt.py` para consultas sob demanda em Huawei MA5600 e MA5800. O script usa Paramiko, assim como o motor SSH de backup do projeto, executa somente comandos `display` e imprime texto ou JSON. A saída JSON preserva a resposta de cada comando; não presuma que tabelas de firmwares diferentes tenham o mesmo formato.

Antes de consultar, identifique a OLT, o comando e, se necessário, a interface GPON no formato `frame/slot`. Se o pedido for uma pergunta operacional, escolha o comando `display` apropriado a partir da documentação do modelo e da versão da CLI. Exemplos iniciais: `display board 0`, `display ont info by-sn <SN>` e, dentro de `interface gpon 0/1`, `display ont optical-info 0 1`. Não adivinhe parâmetros quando faltarem porta, ID ou serial.

Para escolher comandos por assunto e saber quando usar `--gpon`, consulte [references/commands.md](references/commands.md). A lista foi curada a partir das referências fornecidas pelo usuário; confirme no firmware da OLT os comandos ainda não testados.

Para os comandos adicionais de gerência, ONT e uplink encontrados nas páginas ERtech, consulte [references/ertechnol.md](references/ertechnol.md). Ela distingue sintaxes que responderam nos modelos testados das que a CLI rejeitou.

Para atendimento de ONT, siga [references/diagnostico-onu.md](references/diagnostico-onu.md): localize a ONT, leia estado e última queda, consulte histórico e só então sinal, portas e serviço. `dying-gasp` sugere perda de alimentação; `LOSi/LOBi` sugere perda óptica. Se a ONT estiver online, o último motivo é histórico. Se estiver offline e a causa for `-`, não atribua causa sem evidência. `json-filtrado` retorna `data.alerts` com hipótese, gravidade e próxima consulta.

Para link aggregation/LACP no uplink, siga [references/link-aggregation.md](references/link-aggregation.md): descubra o master, leia resumo e membros `SELECTED`/`STANDBY`, depois consulte estado físico e DDM de cada porta. A MA5680T testada não tinha grupo configurado. Não confunda ausência de grupo com falha de protocolo.

Para saber quais comandos da referência externa `olt-huawei-ops` foram aceitos ou rejeitados nos firmwares reais, consulte [references/hermes-audit.md](references/hermes-audit.md). Use as sintaxes confirmadas ali; vários exemplos externos com F/S/P/ID no mesmo comando foram rejeitados pelas OLTs testadas.

Para a bateria completa em três OLTs reais, consulte [references/validacao-real.md](references/validacao-real.md) e o [registro JSON](references/validacao-real-2026-12-15.json). Ele distingue leitura válida, objeto ausente e consulta rejeitada. A bateria amostrou uma porta PON e uma ONT online/offline por equipamento; não infira que todos os clientes foram diagnosticados.

Para escolher a sintaxe de memória, patch, detalhe de placa, porta PON e tráfego de ONT nos firmwares MA5680T R018 e MA5800 R019/R021, consulte [references/compatibilidade-versoes.md](references/compatibilidade-versoes.md). `display mem F/S` e `display patch all` responderam nas três versões; `display memory` e `display patch-information` foram rejeitados nos testes anteriores.

Quando a pergunta exigir cobertura de **todas as placas GPON**, use `scripts/audit_inventory.py` após configurar as mesmas variáveis de conexão do driver. Ele soma estados de ONT e portas PON por placa, sem exportar identificadores de clientes. O [inventário real anonimizado](references/inventario-gpon-real-2026-12-15.json) cobre 22 placas nas três OLTs testadas. Nenhum perfil `mismatch` apareceu nessa leitura; não declare que o ramo foi observado em produção.

## Uso

Requer Python 3.10+ e `paramiko` (`python3 -m pip install 'paramiko>=4,<5'`) no ambiente em que o script roda. Forneça host e credenciais por variáveis de ambiente, sem colocá-las nos argumentos ou no código:

```bash
export OLT_HOST=192.0.2.10 OLT_USER=operador OLT_PASS='senha'
python3 skills/huawei-olt-read/scripts/read_olt.py --command 'display board 0' --format txt
python3 skills/huawei-olt-read/scripts/read_olt.py --command 'display version' --format json-filtrado
python3 skills/huawei-olt-read/scripts/read_olt.py --gpon 0/1 --command 'display ont optical-info 0 1' --format json-bruto
python3 skills/huawei-olt-read/scripts/read_olt.py --interface 'mpu 0/8' --command 'display port state all' --format txt
python3 skills/huawei-olt-read/scripts/read_olt.py --interface 'giu 0/17' --command 'display port traffic 1' --format json-filtrado
```

É possível repetir `--command` na mesma sessão. `--format txt` imprime só as respostas da OLT, sem rótulo do comando. `--format json-bruto` gera `host`, `gpon`, `interface` e `results` com `command` e `output`. `--format json-filtrado` substitui `output` por `data`: extrai versão/patch, uptime, CPU, memória, temperatura, chassi, categorias de alarmes ativos, resumo LACP, estado de ONT, tráfego de ONT, busca por SN e DDM quando reconhece o formato; para outros comandos, devolve linhas úteis em `data.lines`. `--format text` e `--format json` continuam como aliases de `txt` e `json-bruto`. Uma falha encerra a execução com código diferente de zero, sem imprimir resultados parciais. `--read-timeout` aumenta a espera para consultas longas.

Para integrar em outra ferramenta, importe `read_commands` de `scripts/read_olt.py`. Ela recebe `host`, `username`, `password`, lista de comandos e, opcionalmente, `port`, `gpon`, `interface` e `read_timeout`; retorna um dicionário no mesmo formato do JSON. Não imprime nem grava credenciais. O arquivo funciona como módulo Python e CLI, sem depender do Backup Manager.

```python
from read_olt import read_commands  # copie read_olt.py para o pacote da ferramenta

dados = read_commands(host, usuario, senha, ["display board 0"], known_hosts="/caminho/known_hosts")
print(dados["results"][0]["output"])
```

A chave SSH da OLT precisa estar previamente validada em `~/.ssh/known_hosts` ou em um arquivo indicado por `OLT_KNOWN_HOSTS`. O script rejeita chave desconhecida ou diferente; confira o fingerprint por um canal confiável antes de cadastrá-la. Use uma conta da OLT com acesso mínimo de leitura. Como no backup SSH existente, o script prepara a sessão com `undo interactive`, `undo smart` e `scroll`, usa `enable` quando o prompt é `>` e entra em `config` antes das consultas. Com `--gpon` ou `--interface`, entra também na interface solicitada. Os comandos informados pelo operador continuam limitados a `display`; o script não salva configuração.

Não reutilize a conexão entre threads nem inicie consultas em massa à mesma OLT. Saídas de `display` podem conter dados sensíveis: compartilhe apenas os campos necessários. Este utilitário é independente do fluxo de backup do projeto em `engine/drivers/huawei_olt_ssh.py`.

Os alertas agregados de `display alarm active all` são contagens de registros, não contagens de clientes nem prova de falha atual de uma ONT específica. Os alertas de `display lacp link-aggregation summary` mostram ausência de membros selecionados ou presença de standby; confirme estado físico e negociação no par remoto. Não atribua causa definitiva sem cruzar as leituras.

Alertas de `dying-gasp`, `LOSi/LOBi`, `SFi` e `Config state: failed` foram observados em ONTs reais; consulte [references/ocorrencias-reais.md](references/ocorrencias-reais.md). Perfil `mismatch` e grupo LACP sem membros selecionados ainda não foram observados em falha real nesta rodada.

Referências: [guia de SSH para OLT Huawei](https://iatecnologia.net/netmiko-python-olt-huawei/), [comandos básicos da MA5800](https://iatecnologia.net/comandos-basicos-olt-huawei-ma5800/) e [catálogo de operações Huawei](https://github.com/clfigueiredo/hermes-infra-skills/blob/main/.hermes/skills/forumtelecom/olt-huawei-ops/SKILL.md).
