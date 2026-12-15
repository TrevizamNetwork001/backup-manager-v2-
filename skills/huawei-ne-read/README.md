# Leitor Huawei NE

Driver Python independente para consultas de somente leitura em roteadores Huawei NE via SSH. Usa Paramiko, verifica a chave de host e devolve TXT, JSON bruto ou JSON filtrado. Não depende do Backup Manager.

## Instalar

Use Python 3.10 ou superior. Nesta pasta:

```bash
python3 -m venv .venv
source .venv/bin/activate
python -m pip install -r requirements.txt
```

O computador precisa alcançar o SSH do NE. Use uma conta com permissão mínima para `display`.

## Aprovar a chave SSH

Obtenha o fingerprint SHA256 aprovado por um canal confiável. O exemplo usa um endereço reservado para documentação:

```bash
export HUAWEI_NE_HOST=192.0.2.10
export HUAWEI_NE_PORT=22
umask 077
mkdir -p "$HOME/.ssh"
chmod 700 "$HOME/.ssh"
ssh-keyscan -p "$HUAWEI_NE_PORT" -t rsa,ed25519 "$HUAWEI_NE_HOST" > "$HOME/.ssh/huawei_ne_known_hosts.pending"
ssh-keygen -lf "$HOME/.ssh/huawei_ne_known_hosts.pending" -E sha256
```

Compare algoritmo e fingerprint completo com o valor aprovado. Apenas depois:

```bash
mv "$HOME/.ssh/huawei_ne_known_hosts.pending" "$HOME/.ssh/huawei_ne_known_hosts"
export HUAWEI_NE_KNOWN_HOSTS="$HOME/.ssh/huawei_ne_known_hosts"
```

`ssh-keyscan` sozinho não autentica a chave. Para porta diferente de 22, `known_hosts` usa `[host]:porta`. O leitor rejeita chave ausente ou diferente.

## Usar

Leia a senha sem gravá-la no histórico do shell:

```bash
export HUAWEI_NE_USER=leitor
read -rsp 'Senha SSH: ' HUAWEI_NE_PASS
echo
export HUAWEI_NE_PASS
python scripts/read_ne.py --query version --format txt
python scripts/read_ne.py --query cpu --query memory --format json-filtrado
python scripts/read_ne.py --query bgp-peers --query ospf-peers --format json-bruto
```

Repita `--query` para combinar consultas. Veja todos os nomes em [references/commands.md](references/commands.md) ou `--help`. O CLI aceita `--known-hosts CAMINHO` e `--timeout SEGUNDOS`. `txt` imprime apenas a resposta; `json-bruto` guarda cada resposta em `results[].output`; `json-filtrado` extrai versão, CPU e memória, retornando `data.lines` nas demais consultas. Se uma consulta falhar, o processo sai com código 2 e não imprime resultados parciais.

`routes` pode devolver milhares de linhas; a resposta individual tem limite de 2 MiB e o timeout padrão é de 30 segundos. Saídas de interfaces, BGP, VPN, pools e rotas podem revelar topologia ou dados de clientes. Revise antes de compartilhar. O catálogo foi [validado em dois NE8000](references/validacao-real.md); outros firmwares e perfis podem diferir.

## Testar

Testes locais, sem acessar o equipamento:

```bash
python -m unittest discover -s tests -v
python -m py_compile scripts/read_ne.py
python scripts/read_ne.py --help
```

No equipamento autorizado, confira a chave SSH e faça uma leitura curta de `version`, `cpu`, `memory`, `device`, `interfaces` e `alarms`. Compare os números com a tela do NE no mesmo instante. Depois execute somente as consultas de protocolo relevantes. A aceitação de uma consulta não atesta saúde do protocolo.

## Extrair para outra ferramenta

Copie apenas `scripts/read_ne.py` e `requirements.txt`, instale Paramiko e importe `read_commands`:

```python
from read_ne import read_commands

resultado = read_commands(
    host="192.0.2.10",
    username="leitor",
    password=senha_obtida_do_cofre,
    queries=["version", "cpu", "bgp-peers"],
    port=22,
    known_hosts="/caminho/huawei_ne_known_hosts",
    output_format="json-filtrado",
)
print(resultado["results"])
```

A API retorna um dicionário e aceita `json-bruto` ou `json-filtrado`; `txt` é formato do CLI. Trate `ReadError` na aplicação de destino. Não é necessário copiar código do motor de backup.

## Problemas comuns

| Sintoma | Verificação |
| --- | --- |
| Chave SSH ausente ou mudou | Compare novamente com o fingerprint aprovado |
| Autenticação falhou | Confira conta, senha, porta e permissão de leitura |
| Comando rejeitado | Confira firmware, perfil e [validação real](references/validacao-real.md) |
| Timeout ou paginação | Confira `screen-length 0 temporary`; ajuste `--timeout` ou reduza a consulta |

Adaptado da [skill Huawei NE de referência](https://github.com/clfigueiredo/hermes-infra-skills/tree/main/.hermes/skills/forumtelecom/huawei-ne-ops), com escopo independente de somente leitura.
