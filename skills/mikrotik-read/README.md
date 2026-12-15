# Leitor MikroTik RouterOS

Driver Python independente do Backup Manager. Usa Paramiko e SSH com chave do equipamento pré-aprovada. Não grava configuração nem arquivos no roteador.

Para roteiros de diagnóstico e interpretação, consulte a [Wiki](WIKI.md).

## Instalar

```bash
python3 -m venv .venv
.venv/bin/pip install 'paramiko>=4,<5'
```

Confirme o fingerprint SSH do roteador por um canal confiável e cadastre a chave em `known_hosts`. Não use `StrictHostKeyChecking=no`. Crie uma conta RouterOS com permissões mínimas de leitura; o login precisa aceitar SSH. As credenciais são variáveis de ambiente, nunca argumentos de linha de comando:

```bash
export MIKROTIK_HOST=192.0.2.10
export MIKROTIK_USER=leitor
export MIKROTIK_PASS='senha'
export MIKROTIK_PORT=22
export MIKROTIK_KNOWN_HOSTS="$HOME/.ssh/known_hosts"
python3 scripts/read_mikrotik.py --query system --query health --format txt
python3 scripts/read_mikrotik.py --query board --query interface-count --format json-filtrado
python3 scripts/read_mikrotik.py --query bonding --query bonding-monitor-0 --format json-bruto
python3 scripts/read_mikrotik.py --query connection-tracking --query firewall-connections-count --query firewall-nat-count --format json-filtrado
python3 scripts/read_mikrotik.py --query pppoe-active-count --query pppoe-server-count --format json-filtrado
python3 scripts/read_mikrotik.py --query system --query ospf-neighbor-count --query ospfv3-instance-count --query ipv6-static-route-count --query ipv6-dynamic-route-count --format json-filtrado
```

Execute os exemplos a partir desta pasta. `--query` pode ser repetido; `--timeout` define segundos por comando. Saída TXT imprime os resultados em sequência, sem rótulos; JSON inclui consulta, comando e versão. Se algum comando falhar, o processo termina com código 2 e informa o comando. Não há resultados parciais em stdout.

## Em outra ferramenta

Copie `scripts/read_mikrotik.py` e instale Paramiko. A função `read_commands` retorna um dicionário, sem imprimir:

```python
from read_mikrotik import read_commands

resultado = read_commands(
    host, usuario, senha, ["system", "health", "bgp"],
    known_hosts="/caminho/known_hosts", output_format="json-filtrado"
)
print(resultado["results"])
```

O formato do RouterOS 6 e 7 varia. `data.lines` é uma preservação de texto, não uma interpretação de tabela. Para monitorar sem expor clientes, prefira consultas `*-count` e os pares de `system`/`health`. `bonding-monitor-0` consulta o primeiro bonding desde RouterOS 6.48, segundo a documentação oficial; confirme no inventário `bonding` qual interface ocupa esse índice antes de usar. O JSON filtrado reúne em `active-ports` e `inactive-ports` os membros que o RouterOS imprime em várias linhas. O RouterOS 6.45.7 com bond configurado rejeitou esse monitor; use `bonding` e `ethernet-monitor` nessa versão. O BORDA-GIL com 6.49.23 não tem bond, portanto não permitiu validar o monitor. Para CGNAT, `connection-tracking` expõe `total-entries` e `max-entries`; `firewall-nat-stats` pode conter IPs e deve ser anonimizado antes de compartilhar.

## Verificar

```bash
python3 -m unittest discover -s tests -v
python3 scripts/read_mikrotik.py --help
```

Faça uma leitura de `system`, `health` e `interface-count` no seu equipamento e compare a versão. Veja [catálogo](references/commands.md) e [validação real](references/validacao-real.md) para saber onde firmware ou pacote podem rejeitar consultas. O driver usa a mesma política de host key verificada do motor SSH do Backup Manager, mas não depende desse sistema nem usa o backup `/export`.
