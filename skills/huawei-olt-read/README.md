# Leitor de OLT Huawei MA5600 e MA5800

Driver Python independente para executar consultas `display` por SSH e receber a resposta em TXT, JSON bruto ou JSON filtrado. O arquivo [scripts/read_olt.py](scripts/read_olt.py) pode ser copiado para outra ferramenta. Ele usa Paramiko e não chama o Backup Manager.

## O que há nesta pasta

| Arquivo | Finalidade |
| --- | --- |
| [scripts/read_olt.py](scripts/read_olt.py) | Driver e programa de linha de comando |
| [scripts/audit_inventory.py](scripts/audit_inventory.py) | Auditoria reproduzível de todas as placas GPON, sem SN ou MAC na saída |
| [references/commands.md](references/commands.md) | Comandos por assunto, modo de CLI e resultados de campo |
| [references/ertechnol.md](references/ertechnol.md) | Consultas das páginas ERtech e compatibilidade observada |
| [references/diagnostico-onu.md](references/diagnostico-onu.md) | Diagnóstico de cliente, alertas e evidências reais anonimizadas |
| [references/link-aggregation.md](references/link-aggregation.md) | Diagnóstico LACP e testes reais de membros |
| [references/hermes-audit.md](references/hermes-audit.md) | Matriz de validação dos comandos de leitura da skill Hermes |
| [references/validacao-real.md](references/validacao-real.md) | Bateria real de chassi, placas, PON, ONT, portas, alarmes e formatos |
| [references/validacao-real-2026-12-15.json](references/validacao-real-2026-12-15.json) | Registro anonimizado de 170 consultas nas três OLTs |
| [references/compatibilidade-versoes.md](references/compatibilidade-versoes.md) | Comandos corrigidos e testados em R018, R019 e R021 |
| [references/ocorrencias-reais.md](references/ocorrencias-reais.md) | ONTs offline e falha de configuração observadas em alarmes reais |
| [references/inventario-gpon-real-2026-12-15.json](references/inventario-gpon-real-2026-12-15.json) | Contagens e saúde de todas as 22 placas GPON testadas |
| [SKILL.md](SKILL.md) | Instruções para um agente escolher e executar consultas |
| [tests/test_read_olt.py](tests/test_read_olt.py) | Testes locais sem acesso à OLT |
| [requirements.txt](requirements.txt) | Dependência Python |

## 1. Preparar o ambiente

Use Python 3.10 ou mais novo. A partir desta pasta:

```bash
python3 -m venv .venv
source .venv/bin/activate
python -m pip install -r requirements.txt
python -c 'import paramiko; print(paramiko.__version__)'
```

Copie a pasta inteira ou somente `scripts/read_olt.py` e `requirements.txt` para outro projeto. O driver não exige banco de dados nem serviços do Backup Manager.

## 2. Validar a chave SSH da OLT

O driver exige uma chave de host SSH conhecida. Obtenha o fingerprint **aprovado** pelo administrador da OLT ou por um registro confiável da sua rede. Depois de definir `OLT_HOST` e `OLT_PORT` conforme a seção seguinte, capture a chave apresentada pela rede em um arquivo temporário:

```bash
umask 077
mkdir -p "$HOME/.ssh"
chmod 700 "$HOME/.ssh"
ssh-keyscan -p "$OLT_PORT" -t ed25519 "$OLT_HOST" > "$HOME/.ssh/olt_known_hosts.pending"
ssh-keygen -lf "$HOME/.ssh/olt_known_hosts.pending" -E sha256
```

Use `-t rsa` se a chave aprovada for `ssh-rsa`. Compare o algoritmo e **todo o fingerprint SHA256** com o valor aprovado. Só depois da conferência:

```bash
mv "$HOME/.ssh/olt_known_hosts.pending" "$HOME/.ssh/olt_known_hosts"
export OLT_KNOWN_HOSTS="$HOME/.ssh/olt_known_hosts"
```

`ssh-keyscan` apenas coleta a chave oferecida na rede; ele não comprova sua identidade. Para uma porta SSH diferente de 22, a entrada do arquivo usa o formato `[host]:porta`. Uma chave desconhecida ou diferente encerra a consulta.

## 3. Informar a conexão

Defina as variáveis de ambiente na mesma sessão do terminal. Os valores abaixo são **exemplos**; `192.0.2.10` é um endereço reservado para documentação.

```bash
export OLT_HOST=192.0.2.10
export OLT_USER=operador
export OLT_PASS='senha-da-conta-de-leitura'
export OLT_PORT=22
# Opcional: export OLT_KNOWN_HOSTS=/caminho/known_hosts
```

Evite colocar a senha no comando executado, em arquivos versionados ou em capturas de tela. Use uma conta com o menor acesso necessário às consultas.

## 4. Fazer a primeira leitura

O driver prepara cada sessão com `undo interactive`, `undo smart`, `scroll`, `enable` se o prompt inicial for `>`, e `config`. Esse é o mesmo fluxo de entrada usado nos testes reais; `config` apenas seleciona a visão da CLI. Depois, executa os comandos `display` solicitados. Com `--gpon` ou `--interface`, entra na interface correspondente antes da consulta.

Comece com versão e inventário de placas. Os três formatos usam os mesmos comandos:

```bash
python scripts/read_olt.py --command 'display version' --format txt
python scripts/read_olt.py --command 'display version' --format json-bruto
python scripts/read_olt.py --command 'display version' --format json-filtrado
```

`txt` imprime apenas o texto da resposta, sem rótulo do comando. `json-bruto` preserva a resposta em `results[].output`. `json-filtrado` devolve os campos reconhecidos em `results[].data`. A resposta de `display version` fica assim:

```json
{"host":"192.0.2.10","gpon":null,"interface":null,"results":[{"command":"display version","data":{"version":"MA5800V100R021C11","patch":"SPH306"}}]}
```

Para `display ont info <P> <ONT-ID>`, o JSON filtrado traz `data.fields` e `data.alerts`, distinguindo falha atual de último motivo histórico. `display board 0` retorna `data.boards`; `display alarm active all` retorna `data.total`, categorias e alertas agregados; o resumo LACP retorna grupos com contagens `selected`/`standby`. Para saídas sem parser específico, usa `data.lines`, removendo linhas vazias e separadores. Para ver a resposta completa, use `json-bruto` ou `txt`. Os formatos antigos `json` e `text` continuam aceitos como aliases de `json-bruto` e `txt`.

## 5. Consultar placa, alarmes e uplink

Descubra os slots antes de usar comandos que recebem `frame/slot`:

```bash
python scripts/read_olt.py --command 'display board 0' --format txt
python scripts/read_olt.py --command 'display cpu 0/8' --command 'display temperature 0/8' --format json-filtrado
python scripts/read_olt.py --command 'display alarm active all' --format json-bruto --read-timeout 180
```

Substitua `0/8` pelo slot da placa desejada. O histórico de alarmes usa `display alarm history all` e pode produzir uma saída grande. O driver limita a resposta de **cada comando** a 8 MiB e rejeita paginação ou resposta sem prompt final.

Para o uplink da MA5800, escolha o slot da placa de controle mostrado em `display board 0`. Exemplo para uma placa MPU no slot 8:

```bash
python scripts/read_olt.py --interface 'mpu 0/8' --command 'display port state all' --format txt
python scripts/read_olt.py --interface 'mpu 0/8' --command 'display port ddm-info 0' --command 'display port traffic 0' --format json-filtrado
```

Na MA5680T de teste, a placa de uplink X2CS estava no slot 17 e a porta online era a 1. Confirme os números na sua OLT:

```bash
python scripts/read_olt.py --interface 'giu 0/17' --command 'display port state all' --format txt
python scripts/read_olt.py --interface 'giu 0/17' --command 'display port ddm-info 1' --command 'display port traffic 1' --format json-bruto
```

Uma resposta `Failure: The optic module of port is absence` indica que a porta consultada não tem módulo óptico. Confira `display port state all` antes de consultar DDM.

## 6. Consultar ONT

Busque primeiro o SN fora da interface GPON:

```bash
python scripts/read_olt.py --command 'display ont info by-sn 48575443A1B2C3D4' --format json-filtrado
```

Use o F/S/P e o ONT-ID devolvidos pela OLT para consultar sinal e portas. No exemplo abaixo, F/S/P é `0/1/0` e ONT-ID é `1`:

```bash
python scripts/read_olt.py --gpon 0/1 --command 'display ont optical-info 0 1' --format json-bruto
python scripts/read_olt.py --gpon 0/1 --command 'display ont port state 0 1 eth-port all' --format txt
```

Consulte [references/commands.md](references/commands.md) para mais comandos. A sintaxe varia por modelo e firmware.

Para investigar a ONT de um cliente, siga [references/diagnostico-onu.md](references/diagnostico-onu.md). O guia mostra a sequência testada e exemplos reais anonimizados de `dying-gasp`, `LOSi/LOBi` e ONT offline sem causa identificada. `Last down cause` é histórico quando a ONT está online.

Para checar agregação de uplinks e LACP, siga [references/link-aggregation.md](references/link-aggregation.md). O guia registra os membros `SELECTED` e `STANDBY` observados nas duas MA5800 e a ausência de grupo na MA5680T testada.

## 7. Testar e verificar

Execute os testes locais sem conectar a uma OLT:

```bash
python -m unittest discover -s tests -v
python -m py_compile scripts/read_olt.py
```

Depois, em uma OLT autorizada, faça esta sequência curta:

1. `display version`: confira versão e patch com `txt` e `json-filtrado`.
2. `display board 0`: confirme os slots instalados.
3. `display cpu <frame/slot>`: confirme que `data.cpu_percent` é um número.
4. `display alarm active all`: confira a resposta em `json-bruto`; use `--read-timeout 180` se necessário.
5. Se houver uma ONT de teste online, leia `display ont optical-info <pon> <ont-id>` dentro de `--gpon <frame>/<slot>`.

Cada execução deve terminar com código `0` e uma resposta completa. Um erro sai em `stderr` com código diferente de zero; o driver não imprime resultados parciais. `display` é a única família de comandos aceita como entrada. Entrar temporariamente em um modo de interface não salva configuração.

## 8. Usar em outro programa Python

Copie `scripts/read_olt.py` para o pacote da ferramenta e importe `read_commands`:

```python
from read_olt import filtered_data, read_commands

resultado = read_commands(
    host="192.0.2.10",
    username="operador",
    password=senha_obtida_do_cofre,
    commands=["display version", "display board 0"],
    known_hosts="/caminho/known_hosts",
)
print(filtered_data(resultado))
```

`read_commands` retorna a estrutura bruta sem imprimir nada. `filtered_data` a converte para o formato filtrado. Para `interface gpon`, use `gpon="0/1"`; para uplink, use `interface="mpu 0/8"` ou `interface="giu 0/17"`, conforme a placa. `gpon` e `interface` não podem ser usados juntos.

## 9. Auditar todas as placas GPON

Depois de configurar `OLT_HOST`, `OLT_USER`, `OLT_PASS` e a chave SSH aprovada, execute:

```bash
python scripts/audit_inventory.py > auditoria-gpon.json
python -m json.tool auditoria-gpon.json > /dev/null
```

O auditor descobre placas GPON em `display board 0` e, para cada uma, lê `display board F/S`, CPU, memória, temperatura e `display port state all`. Ele emite no JSON apenas contagens de ONTs por estado, contagem de portas PON, estado da placa e métricas; não grava SN, ONT-ID, MAC, IP ou descrições. O progresso por placa vai para `stderr`. A leitura de todas as placas pode demorar alguns minutos; nenhuma configuração é alterada.

## Problemas comuns

| Sintoma | Verificação |
| --- | --- |
| Chave SSH desconhecida ou diferente | Confira o fingerprint aprovado e o arquivo `known_hosts`; não substitua a chave sem verificar a OLT |
| Falha de autenticação | Confira conta, senha, porta SSH e permissão de acesso |
| `TimeoutError` ou paginação | Confira conectividade e aumente `--read-timeout` para consultas longas; o driver interrompe saídas incompletas |
| `% Incomplete command` | Confira os parâmetros do firmware; nesses modelos, alarmes exigiram `all` e CPU exigiu `frame/slot` |
| `Failure: This board does not exist` | Use `display board 0` para descobrir o slot correto |
| Nenhuma ONT descoberta | `display ont autofind all` pode responder que não há ONTs; o JSON filtrado devolve `items: []` |

## Validação realizada

Em 15/12/2026, uma bateria ampliada de leitura foi executada nas MA5800-X15, MA5800-X17 e MA5680T cadastradas no Backup Manager: 170 consultas registradas, cobrindo chassi, placas, alarmes, portas PON, amostras de ONT online/offline, serviço, VLAN, MAC, uplink e LACP. Os três formatos da CLI também passaram nas três OLTs. Consulte [references/validacao-real.md](references/validacao-real.md) para os resultados, limites da amostragem e reprodução.

O JSON estruturado de placas, alarmes e LACP foi repetido nas três OLTs. Os totais de alarmes são instantâneos e variaram entre leituras. A bateria de comandos amostrou uma porta PON e uma ONT online/offline por OLT. Uma consulta posterior a ONTs citadas nos alarmes ativos validou `power_loss`, `optical_loss`, `signal_fail` e `config_not_normal` em ocorrências reais; veja [references/ocorrencias-reais.md](references/ocorrencias-reais.md). `profile_mismatch` e falha real de grupo LACP sem membro selecionado ainda não tiveram ocorrência disponível para validação.

O auditor completo percorreu as **22 placas GPON e 352 portas PON** instaladas nas três OLTs, contando 6.371 ONTs configuradas e nenhum `Match state: mismatch` naquela leitura. O [registro anonimizado por placa](references/inventario-gpon-real-2026-12-15.json) permite repetir e comparar os resultados. Os ramos `profile_mismatch` e `lacp_no_selected_members` passaram em testes simulados pelo caminho completo de SSH até JSON. Uma nova leitura real dos grupos LACP confirmou dois membros `SELECTED` em cada MA5800; nenhum grupo real sem membros selecionados estava disponível sem interromper a rede.

As referências externas usadas na escolha dos comandos estão no fim do [catálogo](references/commands.md).
O resultado comando a comando da comparação com a skill Hermes está em [references/hermes-audit.md](references/hermes-audit.md).
As formas de memória, patch, placa e porta PON confirmadas por versão estão em [references/compatibilidade-versoes.md](references/compatibilidade-versoes.md).
