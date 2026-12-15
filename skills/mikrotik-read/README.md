# Leitor MikroTik RouterOS

Driver Python independente para consultar RouterOS 6 e 7 por SSH e receber TXT, JSON bruto ou JSON filtrado. Usa Paramiko, exige uma chave de host previamente aprovada e executa somente comandos de leitura cadastrados. O arquivo [scripts/read_mikrotik.py](scripts/read_mikrotik.py) pode ser copiado para outra ferramenta; não depende do Backup Manager.

## O que há nesta pasta

| Arquivo | Finalidade |
| --- | --- |
| [scripts/read_mikrotik.py](scripts/read_mikrotik.py) | Driver Python e programa de linha de comando |
| [references/commands.md](references/commands.md) | Catálogo de nomes de consulta e comandos RouterOS |
| [references/validacao-real.md](references/validacao-real.md) | Resultados e limites dos testes em equipamentos reais |
| [WIKI.md](WIKI.md) | Roteiros de diagnóstico e interpretação |
| [SKILL.md](SKILL.md) | Instruções para agentes escolherem consultas seguras |
| [tests/test_reader.py](tests/test_reader.py) | Testes locais sem conexão com roteadores |
| [requirements.txt](requirements.txt) | Dependência para instalação em outro ambiente |

## 1. Instalar

Use Python 3.10 ou mais novo. A partir desta pasta:

```bash
python3 -m venv .venv
source .venv/bin/activate
python -m pip install -r requirements.txt
python -c 'import paramiko; print(paramiko.__version__)'
```

O driver precisa alcançar a porta SSH do roteador. Para um equipamento atrás de `dstnat`, informe a porta externa cadastrada no redirecionamento. A conta RouterOS deve ter somente as permissões necessárias às consultas. O programa não usa `/export`, não faz backup e não grava configuração.

## 2. Conferir a chave SSH

Obtenha o fingerprint SHA256 **aprovado** por um canal confiável. Defina o host e a porta e capture a chave apresentada pela rede em um arquivo temporário:

```bash
export MIKROTIK_HOST=192.0.2.10
export MIKROTIK_PORT=22
umask 077
mkdir -p "$HOME/.ssh"
chmod 700 "$HOME/.ssh"
ssh-keyscan -p "$MIKROTIK_PORT" -t rsa,ed25519 "$MIKROTIK_HOST" > "$HOME/.ssh/mikrotik_known_hosts.pending"
ssh-keygen -lf "$HOME/.ssh/mikrotik_known_hosts.pending" -E sha256
```

Compare o algoritmo e o fingerprint completo com o registro aprovado para **esse roteador e essa porta**. Só depois da comparação:

```bash
mv "$HOME/.ssh/mikrotik_known_hosts.pending" "$HOME/.ssh/mikrotik_known_hosts"
export MIKROTIK_KNOWN_HOSTS="$HOME/.ssh/mikrotik_known_hosts"
```

`ssh-keyscan` coleta a chave oferecida pela rede; ele não comprova a identidade do roteador. Em porta diferente de 22, a entrada em `known_hosts` usa `[host]:porta`. Uma chave desconhecida ou diferente interrompe a consulta. Não use `StrictHostKeyChecking=no`.

## 3. Informar a conta

Os valores abaixo são exemplos. `192.0.2.10` é reservado para documentação. A senha é lida sem aparecer no comando nem no histórico do shell:

```bash
export MIKROTIK_USER=leitor
read -rsp 'Senha SSH: ' MIKROTIK_PASS
echo
export MIKROTIK_PASS
```

Se a porta não for 22, altere `MIKROTIK_PORT`. O CLI também aceita `--known-hosts /caminho/arquivo` e `--timeout SEGUNDOS` por comando. Não inclua senha, IP de cliente ou saída bruta em arquivos versionados.

## 4. Fazer a primeira leitura

Teste uma consulta por vez para conferir os três formatos:

```bash
python scripts/read_mikrotik.py --query system --format txt
python scripts/read_mikrotik.py --query system --format json-bruto
python scripts/read_mikrotik.py --query system --format json-filtrado
```

`txt` imprime somente a resposta do RouterOS. `json-bruto` preserva o texto em `results[].output`. `json-filtrado` retorna `results[].data`: pares como `cpu-load`, `free-memory` e `total-memory`, contagens numéricas em `count` e, em `system`, `memory-used-percent` quando as unidades são reconhecidas. Outras tabelas podem aparecer em `data.lines`; isso preserva linhas, sem afirmar que todos os campos foram interpretados. O JSON inclui a versão detectada e o comando executado.

`--query` pode ser repetido. Uma falha encerra o processo com código 2 e mensagem em `stderr`, sem resultados parciais em `stdout`. Use `--help` e o [catálogo](references/commands.md) para ver os nomes aceitos. `bgp` e `ospf` escolhem o comando conforme a versão detectada.

## 5. Escolher consultas de diagnóstico

```bash
# Saúde e recursos
python scripts/read_mikrotik.py --query system --query board --query health --format json-filtrado

# BNG PPPoE: contagens sem listar assinantes
python scripts/read_mikrotik.py --query pppoe-active-count --query pppoe-server-count --query interface-count --format json-filtrado

# OSPF e IPv6 no RouterOS 7
python scripts/read_mikrotik.py --query ospf-neighbor-count --query ospfv3-instance-count --query ipv6-static-route-count --query ipv6-dynamic-route-count --format json-filtrado

# Bonding: confira primeiro se há bond e qual ocupa o índice zero
python scripts/read_mikrotik.py --query bonding --query bonding-count --format json-bruto
python scripts/read_mikrotik.py --query bonding-monitor-0 --format json-filtrado
```

`bonding-monitor-0` exige um bond no índice zero e firmware compatível; não execute a segunda linha de bonding se a contagem for zero. O RouterOS 6.45.7 testado rejeitou o monitor, mesmo com bond configurado. O monitor respondeu no RouterOS 7.23.8 com bond `802.3ad`; o parser reúne portas impressas em várias linhas. Um bond `balance-rr` não confirma LACP.

Em BNG, `pppoe-server-count` conta entradas configuradas, sem provar que estão habilitadas. Rotas IPv6 marcadas como dinâmicas podem surgir de sessões PPPoE mesmo quando o prefixo atribuído a cada cliente é fixo. Para CGNAT, consulte `connection-tracking` e as contagens de firewall; veja a [Wiki](WIKI.md). `ppp-active`, logs, NAT detalhado e outras saídas brutas podem conter dados de assinantes: use apenas quando necessário e revise antes de compartilhar.

## 6. Testar

Testes locais, sem conexão com roteador:

```bash
python -m unittest discover -s tests -v
python -m py_compile scripts/read_mikrotik.py
python scripts/read_mikrotik.py --help
```

Depois, em um MikroTik autorizado, confirme a chave e faça uma sequência curta:

1. `system` em `txt` e `json-filtrado`: confirme versão, CPU e memória.
2. `interface-count` e `route-count`: confira se `data.count` é numérico.
3. `bgp` ou `ospf`, se configurados: confirme que a versão escolheu o caminho RouterOS 6 ou 7 correto. Tabela vazia não prova falha.
4. Para BNG, use `pppoe-active-count` e `pppoe-server-count`; compare com o painel do roteador no mesmo instante.
5. Para LACP, verifique `bonding-count` antes de `bonding-monitor-0` e confira membros ativos/inativos no par remoto.

Cada execução bem-sucedida retorna código 0. O limite é de 2 MiB por resposta e o timeout padrão é de 20 segundos por comando. Os [testes reais documentados](references/validacao-real.md) cobrem RouterOS 6.45.7, 6.49.23, 7.18 e 7.23.8; não foram provocadas falhas de peers ou de links para teste.

## 7. Extrair para outra ferramenta

Copie `scripts/read_mikrotik.py` e `requirements.txt` para outro projeto, instale a dependência e forneça um arquivo `known_hosts` com a chave aprovada. O driver não exige banco de dados nem serviços do Backup Manager. Se o arquivo estiver ao lado do código que o importa:

```python
from read_mikrotik import read_commands

resultado = read_commands(
    host="192.0.2.10",
    username="leitor",
    password=senha_obtida_do_cofre,
    queries=["system", "pppoe-active-count", "bgp"],
    port=22,
    known_hosts="/caminho/mikrotik_known_hosts",
    output_format="json-filtrado",
)
print(resultado["results"])
```

`read_commands` retorna um dicionário sem imprimir. Os formatos da API são `json-bruto` e `json-filtrado`; o formato `txt` pertence ao CLI. A ferramenta que importar o driver deve guardar a senha em um cofre ou variável de ambiente e tratar `ReadError`. Não execute o arquivo de testes em produção para fazer consultas reais.

## Problemas comuns

| Sintoma | Verificação |
| --- | --- |
| Chave SSH desconhecida ou diferente | Compare o fingerprint por canal confiável; não aprove a chave apenas porque a rede respondeu |
| Autenticação falhou | Confira conta, senha, permissão de leitura e porta SSH |
| Conexão recusada por `dstnat` | Confira IP e porta externos, regra, lista de origens permitidas e acesso ao SSH interno |
| Consulta rejeitada | Confira versão, pacote e se a função existe no equipamento; veja a validação real |
| Tempo esgotado ou saída grande | Reduza a consulta ou ajuste `--timeout`; o driver não imprime resultado parcial |

As consultas são somente de leitura e não executam `/export`, alterações de configuração ou gravação de arquivos no roteador.
