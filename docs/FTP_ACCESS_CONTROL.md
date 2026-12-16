# Controle de origem do FTP

Este documento cobre somente o controle de origens do **FTP de recebimento** do Backup Manager V2.

**Escopo da lista do painel:** ela aceita **somente endereços IPv4 e blocos CIDR IPv4**; IPv6 não é aceito. Cadastre aqui os IPv4 públicos de **origem dos equipamentos que enviam arquivos ao FTP**, conforme vistos pelo servidor após NAT. Quando o tráfego chega por rede privada ou VPN sem NAT, cadastre a origem IPv4 privada que o servidor realmente vê. Esta lista não libera o Backup Manager para iniciar SSH em um equipamento. Para timeout de SSH Pull com NAT no caminho de saída, consulte [SSH Pull quando o servidor de backup usa NAT](SSH_NAT.md) e a ACL SSH do equipamento de destino.

## Configuração no painel

Uma instalação nova feita por `setup.sh` inicia com `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16` e `100.64.0.0/10` no painel e no firewall. Esses blocos não incluem origens públicas após NAT; inclua a origem pública efetiva quando necessário. O `--resume` conserva a lista existente. A instalação avançada por `install.sh` usa os CIDRs passados por `--ftp-allow-cidr`.

Em **Configurações → Origens permitidas no FTP**, um administrador informa um IPv4 ou bloco CIDR por linha e clica em **Salvar origens FTP**. Para um único endereço, use `/32`, por exemplo `198.51.100.10/32`. Informe o **IP de origem visto pelo servidor depois do NAT**. A aplicação aceita de 1 a 32 entradas IPv4, com prefixo de `/8` a `/32`; normaliza endereços de rede e remove duplicatas. A alteração é auditada como `ftp.access.changed`. Outros papéis podem consultar a lista, mas não alterá-la.

### Exemplo de preenchimento

O exemplo abaixo mostra um IPv4 individual e um bloco CIDR no campo **Redes e IPs permitidos**. Ambos usam faixas reservadas para documentação, não representam endereços de uma instalação real:

```text
192.0.2.10/32
198.51.100.0/24
```

Substitua os endereços de exemplo pela **origem real vista pelo servidor**. Use `/32` para um único IPv4. O IP `203.0.113.10` usado nos comandos das wikis representa o **destino FTP**, portanto não entra nesta lista de **origens**. Inclua uma origem privada somente se o servidor realmente a enxergar, por exemplo por rota privada ou VPN; quando houver NAT, informe o IPv4 de saída após NAT. Clique **Salvar origens FTP** e aguarde o indicador **Aplicada no firewall** antes de testar o envio.

A lista é explícita: não é calculada automaticamente por ASN ou rota BGP. Ao receber outra rede do provedor ou IP público de equipamento, acrescente o CIDR no painel e confirme o indicador **Aplicada no firewall** antes de depender do envio. **Aguardando aplicação** significa que a revisão salva ainda não foi confirmada pelo aplicador no host; verifique o serviço antes de presumir que a nova origem está liberada. Remover um CIDR pode interromper o próximo envio dos equipamentos que usam aquela origem.

## Aplicação no host

O Compose publica somente IPv4 nas portas TCP **21** e **30000–30009**. As antigas regras amplas do UFW para FTP foram removidas. Como as portas do contêiner passam pelo encaminhamento do Docker, a restrição de origem é aplicada na cadeia `DOCKER-USER` do `iptables`, para tráfego que entra pela interface configurada e tem como destino original o IPv4 do serviço FTP nessas portas. Cada CIDR permitido retorna ao processamento normal do Docker; os demais recebem `REJECT`. Isso limita a conexão de rede e não substitui a autenticação da conta FTP nem o isolamento da pasta por equipamento.

O aplicador [`scripts/ftp_acl_host.py`](../scripts/ftp_acl_host.py) lê a revisão do banco pelo comando `php artisan ftp:acl-export`, valida os CIDRs e troca a cadeia ativa entre `BM_FTP_A` e `BM_FTP_B`. Em caso de indisponibilidade temporária da aplicação, usa a última lista aplicada em `/etc/backup-manager-v2/ftp-acl.json` (arquivo root, modo `0600`). Após aplicar uma revisão do painel, grava esse arquivo e marca a revisão com `php artisan ftp:acl-applied`. Não edite diretamente o arquivo de fallback para cadastrar redes; use o painel.

O serviço [`backup-manager-ftp-acl.service`](../scripts/backup-manager-ftp-acl.service) e o [timer](../scripts/backup-manager-ftp-acl.timer) são instalados em `/etc/systemd/system`. O timer é habilitado, inicia após o boot e reconcilia a regra aproximadamente a cada minuto; o serviço tenta novamente após falha. O script usa `/opt/backup-manager-v2`; configure a interface e o IPv4 de destino em `/etc/backup-manager-v2/ftp-acl.env` (`BACKUP_FTP_ACL_INTERFACE` e `BACKUP_FTP_ACL_DESTINATION`). O script também contém valores de fallback legados; confirme os valores efetivos antes de publicar o FTP. Se a topologia, IP ou faixa passiva mudar, revise também o Compose e valide a publicação antes de considerar a proteção efetiva. O timer não constitui prova de bloqueio sem intervalo durante uma reinicialização; isso exige ensaio específico de boot/rede externa.

Ao reconstruir esta instância em outro host, aplique a migration `2026_10_02_194500_add_ftp_acl_to_application_settings_table.php`, configure a lista no painel e confirme que `ftp:acl-export` retorna uma revisão positiva. Configure interface e destino no arquivo de ambiente do serviço antes de publicar o FTP. O `install.sh` da raiz faz isso na instalação inicial. Para instalação manual das unidades:

```bash
install -m 0644 scripts/backup-manager-ftp-acl.service scripts/backup-manager-ftp-acl.timer /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now backup-manager-ftp-acl.timer
systemctl start backup-manager-ftp-acl.service
```

Confirme as regras efetivas em `DOCKER-USER` e a conectividade de uma origem autorizada antes de depender do serviço. Se o aplicativo ainda não estiver disponível, o aplicador só conseguirá usar o fallback depois que `/etc/backup-manager-v2/ftp-acl.json` tiver sido criado por uma aplicação bem-sucedida anterior. As regras UFW amplas não devem ser recriadas como forma de cadastrar novos IPs; a lista do painel é a fonte de verdade neste host.

Comandos de diagnóstico no host, sem revelar credenciais:

```bash
systemctl status backup-manager-ftp-acl.timer
systemctl show backup-manager-ftp-acl.service -p Result -p ExecMainStatus
iptables -S DOCKER-USER
iptables -S BM_FTP_A
iptables -S BM_FTP_B
docker compose exec -T app php artisan ftp:acl-export
```

Uma das cadeias `BM_FTP_*` deve estar apontada por `DOCKER-USER` e conter os CIDRs atuais seguidos de `REJECT`. O painel compara `ftp_acl_revision` com `ftp_acl_applied_revision` para mostrar o estado. Se permanecer **Aguardando aplicação**, confira `journalctl -u backup-manager-ftp-acl.service` e a disponibilidade do Docker/banco. O serviço roda como root no host; a conta web não executa comandos de firewall.

## Validação e limites

Para validar a instalação, compare `ftp_acl_revision` com `ftp_acl_applied_revision`, confira a cadeia ativa `BM_FTP_*` e sua regra final de rejeição, execute `docker compose config --quiet` e faça um envio real de uma origem autorizada. Confirme no painel o recebimento armazenado, a execução concluída e a integridade do artefato. Para comprovar o bloqueio de origens não autorizadas ou o comportamento após reinicialização, faça ensaios específicos desses cenários.

Para diagnosticar ausência de arquivo, confira primeiro a origem pós-NAT e a regra, depois conectividade nas portas de controle e passivas, autenticação da conta, log do equipamento e recibos no painel. O controle de origem não agenda backup e não prova que o equipamento tenha gerado um arquivo. Para configurar o envio, escolha o [guia do equipamento](WIKI_EQUIPAMENTOS.md).
