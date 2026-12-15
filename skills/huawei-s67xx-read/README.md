# Leitor Huawei S67xx

Driver Python independente para consultar switches Huawei S6720/S6730/S67xx por SSH. O arquivo [scripts/read_switch.py](scripts/read_switch.py) usa Paramiko e devolve TXT, JSON bruto ou JSON filtrado; não depende do Backup Manager e não altera configuração.

## Arquivos

| Arquivo | Finalidade |
| --- | --- |
| [scripts/read_switch.py](scripts/read_switch.py) | Driver e programa de linha de comando |
| [requirements.txt](requirements.txt) | Dependência Python |
| [references/commands.md](references/commands.md) | Consultas aceitas e parâmetros |
| [references/validacao-real.md](references/validacao-real.md) | Resultado observado no S6730 testado |
| [SKILL.md](SKILL.md) | Orientação de uso para agentes |
| [tests/test_reader.py](tests/test_reader.py) | Testes locais sem switch |

## 1. Instalar

Use Python 3.10 ou mais novo. A partir desta pasta:

```bash
python3 -m venv .venv
source .venv/bin/activate
python -m pip install -r requirements.txt
python -c 'import paramiko; print(paramiko.__version__)'
```

O computador que executa o leitor precisa alcançar a porta SSH do switch. Use uma conta com permissões mínimas para `display`. O driver é independente do banco de dados, dos contêineres e dos serviços do Backup Manager.

## 2. Validar a chave SSH

Obtenha o fingerprint SHA256 **aprovado** do switch por um canal confiável. Defina host e porta e capture a chave oferecida pela rede:

```bash
export HUAWEI_SW_HOST=192.0.2.10
export HUAWEI_SW_PORT=22
umask 077
mkdir -p "$HOME/.ssh"
chmod 700 "$HOME/.ssh"
ssh-keyscan -p "$HUAWEI_SW_PORT" -t rsa,ed25519 "$HUAWEI_SW_HOST" > "$HOME/.ssh/huawei_sw_known_hosts.pending"
ssh-keygen -lf "$HOME/.ssh/huawei_sw_known_hosts.pending" -E sha256
```

Compare algoritmo e fingerprint completo com o valor aprovado. Só depois:

```bash
mv "$HOME/.ssh/huawei_sw_known_hosts.pending" "$HOME/.ssh/huawei_sw_known_hosts"
export HUAWEI_SW_KNOWN_HOSTS="$HOME/.ssh/huawei_sw_known_hosts"
```

`ssh-keyscan` coleta, mas não autentica a chave. Em porta diferente de 22, `known_hosts` usa `[host]:porta`. O leitor rejeita chave ausente ou diferente; não use `StrictHostKeyChecking=no`.

## 3. Informar a conta

Os valores são exemplos; `192.0.2.10` é um endereço reservado para documentação. Leia a senha sem gravá-la no histórico do shell:

```bash
export HUAWEI_SW_USER=leitor
read -rsp 'Senha SSH: ' HUAWEI_SW_PASS
echo
export HUAWEI_SW_PASS
```

Para porta diferente, altere `HUAWEI_SW_PORT`. O CLI também aceita `--known-hosts /caminho/arquivo` e `--timeout SEGUNDOS` por comando.

## 4. Fazer a primeira leitura

```bash
python scripts/read_switch.py --query version --format txt
python scripts/read_switch.py --query version --format json-bruto
python scripts/read_switch.py --query version --format json-filtrado
python scripts/read_switch.py --query cpu --query memory --query temperature --format json-filtrado
```

O leitor abre um shell SSH, executa `screen-length 0 temporary` para essa sessão e então somente os comandos `display` cadastrados. `txt` imprime a resposta sem rótulos; `json-bruto` preserva `results[].output`; `json-filtrado` devolve `results[].data`. Versão, CPU e memória têm campos estruturados quando o formato é reconhecido. Outras tabelas aparecem em `data.lines`, sem interpretação adicional. O JSON inclui versão, consulta e comando.

`--query` pode ser repetido. Se algum comando falhar, o processo termina com código 2 e explica a consulta em `stderr`, sem imprimir resultados parciais em `stdout`. Use `--help` e o [catálogo](references/commands.md) para ver todas as opções.

## 5. Diagnosticar portas, VLAN e Eth-Trunk

Descubra identificadores antes de detalhar uma porta ou grupo:

```bash
python scripts/read_switch.py --query interfaces --query eth-trunk --query vlans --format json-bruto
```

Substitua os IDs de exemplo pelos existentes no seu switch:

```bash
python scripts/read_switch.py --query interface --query interface-errors --interface 10GE1/0/1 --format json-bruto
python scripts/read_switch.py --query transceiver --interface 10GE1/0/1 --format json-filtrado
python scripts/read_switch.py --query eth-trunk-id --trunk 1 --format json-bruto
python scripts/read_switch.py --query vlan-id --vlan 100 --format txt
```

Porta sem módulo óptico pode rejeitar `transceiver`. Para contexto, consulte `stp`, `lldp`, `stack`, `alarms` e `mac-flapping` conforme o sintoma. `routes`, `acl`, `traffic-policies`, `interface-descriptions` e saídas brutas podem revelar topologia ou dados operacionais; revise antes de compartilhar. A referência de origem contém exemplos de mudança de configuração, que não fazem parte deste leitor.

## 6. Testar

Testes locais sem conexão ao switch:

```bash
python -m unittest discover -s tests -v
python -m py_compile scripts/read_switch.py
python scripts/read_switch.py --help
```

Em um S67xx autorizado, confira a chave SSH antes de fazer esta sequência curta:

1. `version` em TXT e JSON filtrado: confirme a versão VRP.
2. `cpu` e `memory`: confirme campos numéricos; compare com a tela do switch no mesmo instante.
3. `device` e `interfaces`: confira o inventário sem concluir saúde pela presença da tabela.
4. `eth-trunk`, `stp` e `alarms`: observe o estado atual; use IDs descobertos para detalhar grupos e portas.
5. Se houver óptica, consulte `transceiver` em uma porta escolhida.

O S6730-H48X6C V200R019C10SPC500 passou nas consultas da [validação real](references/validacao-real.md). A saída de cada comando é limitada a 2 MiB; o timeout padrão é 30 segundos. Firmware, pacote ou perfil de acesso podem rejeitar uma consulta. O programa não executa `system-view`, `save` nem `/export`.

## 7. Extrair para outra ferramenta

Copie `scripts/read_switch.py` e `requirements.txt` para o projeto de destino. Instale Paramiko, forneça um `known_hosts` aprovado e importe `read_commands`:

```python
from read_switch import read_commands

resultado = read_commands(
    host="192.0.2.10",
    username="leitor",
    password=senha_obtida_do_cofre,
    queries=["version", "cpu", "interfaces"],
    port=22,
    known_hosts="/caminho/huawei_sw_known_hosts",
    output_format="json-filtrado",
)
print(resultado["results"])
```

`read_commands` retorna um dicionário sem imprimir. A API aceita `json-bruto` ou `json-filtrado`; `txt` é formato do CLI. A ferramenta de destino deve guardar a senha em cofre ou variável de ambiente e tratar `ReadError`. Não é necessário copiar código do motor de backup.

## Problemas comuns

| Sintoma | Verificação |
| --- | --- |
| Chave SSH ausente ou mudou | Compare o fingerprint aprovado; não aceite automaticamente a chave da rede |
| Autenticação falhou | Confira conta, senha, porta e permissão de leitura |
| Comando rejeitado | Confira firmware, perfil, parâmetros e [validação real](references/validacao-real.md) |
| Porta ou VLAN inexistente | Descubra IDs em `interfaces`, `eth-trunk` e `vlans` antes do detalhe |
| Paginação ou timeout | Confira a resposta a `screen-length 0 temporary`; reduza a consulta ou aumente `--timeout` |

Fonte de domínio: [skill Huawei S67xx de referência](https://github.com/clfigueiredo/hermes-infra-skills/tree/main/.hermes/skills/forumtelecom/huawei-s67xx-switch-ops). Os comandos foram selecionados e validados para este leitor independente de somente leitura.
