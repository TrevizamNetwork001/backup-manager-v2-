<div align="center">

# 🛡️ Backup Manager V2

**Backups de equipamentos de rede com inventário, validação, histórico e monitoramento em um único painel.**

Desenvolvido por **[Cristiano Trevizam / Trevizam Network](https://github.com/TrevizamNetwork001)** para provedores de internet acompanharem os backups de seus equipamentos e saberem se um arquivo foi realmente recebido, validado e armazenado. Cada cliente pode manter sua própria instalação e seus arquivos em seu ambiente.

[Visão geral](#visao-geral) · [Instalação](#instalacao) · [Documentação](#documentacao) · [Versões](#versoes) · [Relatar um bug](#bugs)

</div>

---

<a id="visao-geral"></a>
## 🧭 O que o sistema oferece

| Área | Recursos |
| --- | --- |
| **Inventário** | Sites/POPs, equipamentos, fabricante, tipo, função, modelo e sugestões de modelos. |
| **Acesso** | Credenciais SSH protegidas, contas FTP por equipamento e controle das origens permitidas no FTP. |
| **Políticas** | Coleta via SSH, recebimento FTP, agenda, execução manual, retenção e associação por equipamento. O backup completo A10 usa um fluxo específico. |
| **Backups** | Execuções e recebimentos FTP, validação dos arquivos, artefatos disponíveis, download, versões de configuração e análise de falhas. |
| **Operação** | Dashboard, saúde de equipamentos e backups, estado da engine, espaço ocupado pelos backups e alertas pelo Telegram. |
| **Administração** | Usuários com permissões, auditoria, relatórios, exportações, exclusão segura e chave de recuperação da instância. |
| **Cópia externa** | MEGA opcional para cópias criptografadas dos equipamentos e dos dados cadastrados no painel, com progresso e retenção configurável. |
| **Integração** | API v2 de leitura com tokens e IPs autorizados; integração opcional com agentes externos como o Hermes. |

O fluxo é simples: **cadastre o equipamento → configure o acesso → associe uma política → execute ou receba o backup → confira a execução e o artefato disponível**. Um comando bem-sucedido no equipamento, sozinho, não comprova que o arquivo foi armazenado no Backup Manager.

> [!NOTE]
> O catálogo de modelos ajuda no cadastro, mas não significa que todo fabricante ou modelo tenha um driver de backup homologado. Consulte o guia do equipamento e valide um backup real antes de depender da agenda.

### 🧰 Equipamentos e métodos documentados

| Família | Fluxo documentado |
| --- | --- |
| MikroTik RouterOS 6/7 | Configuração via SSH ou envio FTP `.rsc` |
| Huawei OLT | Envio FTP de configuração |
| Huawei VRP: switch, roteador e BNG | SSH ou envio FTP, conforme a política |
| ZTE OLT | Envio FTP de configuração |
| VSOL OLT | SSH ou FTP conforme o modelo |
| A10 Thunder | Backup completo pelo fluxo específico A10 |

Os comandos, limitações e critérios de sucesso estão na [wiki por equipamento](docs/WIKI_EQUIPAMENTOS.md).

<a id="documentacao"></a>
## 📚 Documentação

| Assunto | Guia |
| --- | --- |
| Funcionamento do painel e seus fluxos | [Wiki do sistema](docs/WIKI_SISTEMA.md) |
| Configuração e testes por fabricante | [Wiki por equipamento](docs/WIKI_EQUIPAMENTOS.md) |
| Fabricantes, tipos e sugestões de modelos | [Catálogo de modelos](docs/MODEL_CATALOG.md) |
| Permissões de usuários e auditoria | [Permissões](docs/RBAC.md) · [Auditoria](docs/AUDIT.md) |
| Relatórios, notificações e operação | [Relatórios](docs/REPORTS.md) · [Telegram](docs/TELEGRAM_NOTIFICATIONS.md) · [Saúde da engine](docs/ENGINE_HEALTH.md) |
| Integrações de leitura | [Referência da API v2](docs/API_REFERENCE_V2.md) · [Exemplo com Hermes Agent](docs/HERMES_INTEGRATION.md) |
| Instalação, atualização e recuperação | [Guia passo a passo](docs/INSTALL.md) · [Instalação abaixo](#instalacao) · [Atualização](docs/UPGRADE.md) · [Recuperação](docs/DISASTER_RECOVERY.md) |
| Exclusão completa e espaço dos arquivos | [Exclusão de equipamento](docs/DEVICE_PURGE.md) |

<a id="instalacao"></a>
## 🚀 Guia de instalação

### Caminho rápido: servidor Linux novo

Veja o [guia de instalação passo a passo](docs/INSTALL.md) para saber o que preparar, o que responder ao assistente e como entrar no painel.

Em Debian ou Ubuntu, com acesso administrativo e internet, rode:

```bash
sudo apt-get update
sudo apt-get install -y git
sudo git clone https://github.com/TrevizamNetwork001/backup-manager-v2-.git /opt/backup-manager-v2
cd /opt/backup-manager-v2
sudo bash setup.sh
```

O `setup.sh` é o instalador guiado: pede o endereço HTTPS do painel e confirma os endereços de rede, depois chama `install.sh` para instalar Docker e Compose, configurar os serviços, iniciar os contêineres e preparar o banco. Ao final, mostra o endereço do painel e a senha inicial. Para retomar uma instalação interrompida **na mesma VM**, rode `sudo bash setup.sh --resume`. Não copie os arquivos `.env` de outra instalação.

O receptor FTP fica desligado até você cadastrar as origens permitidas no painel. Os requisitos de rede e as opções avançadas estão abaixo.

O painel pode ser acessado por domínio ou IPv4, sempre por HTTPS. Sem certificado fornecido, o instalador gera um certificado local. As etapas abaixo são para uma **instalação nova**; para uma instância existente, siga o [guia de atualização](docs/UPGRADE.md).

### 1. Preparar o servidor

- Use Debian ou Ubuntu com systemd, apt, acesso administrativo e acesso à internet para os pacotes e imagens. O instalador instala os programas do host que faltarem e, em servidor novo, configura o repositório oficial do Docker para instalar Engine e Compose.
- Se já houver Docker instalado sem Compose, ou pacotes Docker conflitantes, o instalador interrompe a operação para preservar os outros serviços do host.
- Opcionalmente, forneça certificado TLS e chave privada. Sem eles, o instalador gera um certificado local para o domínio ou IP informado. O navegador avisará que esse certificado não tem autoridade confiável; confira o endereço e a impressão digital antes de aceitá-lo, ou instale sua CA interna nos computadores que abrirão o painel.
- Defina a interface de entrada do FTP e o IPv4 de destino visto pelo servidor após NAT. No modo guiado, cadastre os CIDRs de origem autorizados no painel após o primeiro acesso. Abra no firewall externo apenas as portas necessárias: HTTPS e, para as origens autorizadas, FTP TCP 21 e 30000–30009.

O instalador exige o checkout em `/opt/backup-manager-v2`:

```bash
sudo git clone https://github.com/TrevizamNetwork001/backup-manager-v2-.git /opt/backup-manager-v2
cd /opt/backup-manager-v2
```

Para instalar uma versão publicada específica, selecione sua tag antes de executar o instalador. Por exemplo, para a v2.5.13:

```bash
sudo git checkout v2.5.13
```

Use a tag desejada em instalações futuras. O `setup.sh` e o `install.sh` instalam o código presente nesse checkout: as alterações das páginas web, incluindo os blocos recolhidos de Configurações e Notificações, já vêm na versão escolhida. O instalador compila as páginas durante a instalação; não é preciso editar o script para incluir essas mudanças. Para verificar os parâmetros sem alterar o host, acrescente `--preflight` ao comando abaixo.

### 2. Instalar

Na VM limpa, o modo guiado pede a URL HTTPS e confirma a interface e o IPv4 recebido pelo host após NAT. Se os equipamentos acessarem outro IPv4 público, informe-o como endereço passivo do FTP; caso contrário, aceite o valor sugerido. O assistente inicia o receptor FTP e libera inicialmente as origens `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16` e `100.64.0.0/10`. A lista aparece em **Configurações → Origens permitidas no FTP** e pode ser ajustada conforme a origem vista após NAT. Para conferir os dados sem instalar, use `sudo bash setup.sh --preflight`.

```bash
sudo bash setup.sh
```

Se a conexão cair durante a instalação, execute `sudo bash setup.sh --resume` na mesma VM; o assistente preserva os segredos existentes. Use o comando completo abaixo para opções avançadas, como TLS próprio, GeoIP ou A10 SFTP.

Exemplo com IPs reservados para documentação; substitua todos os endereços pela rede real:

```bash
sudo bash install.sh \
  --url https://192.0.2.10 \
  --ftp-interface eth0 \
  --ftp-destination 192.0.2.10 \
  --ftp-allow-cidr 192.0.2.0/24
```

Para um domínio, use `--url https://backup.exemplo.com`; você também pode informar `--tls-cert /caminho/fullchain.pem --tls-key /caminho/privkey.pem`. Para porta HTTPS alternativa, acrescente `:8443` à URL. Se o IPv4 público anunciado aos equipamentos for diferente do IPv4 recebido pela VM após NAT, use `--ftp-passive-address IPV4_PUBLICO`; `--ftp-destination` continua sendo o endereço recebido pelo host. A porta HTTP 80 redireciona para a URL HTTPS. O instalador instala os programas necessários, cria os segredos, constrói as imagens, instala as dependências da aplicação, detecta a sub-rede Docker para configurar os proxies confiáveis, inicia banco e containers, aplica migrações e políticas padrão, configura o proxy Nginx, a rotação de logs e o firewall de origens FTP. Ele não modifica instalações existentes sem `--resume` e nunca troca a `APP_KEY` ao retomar.

Para cada cliente, use um checkout limpo no servidor daquela instância. A instalação nova gera uma `APP_KEY` aleatória própria; não copie `.env` ou `app/.env` de outra instalação. O `setup.sh` exige `--resume` explícito quando encontra segredos existentes, somente para retomar a mesma instância. O instalador atual usa caminhos, portas e nomes de contêiner fixos por host; várias instâncias no mesmo servidor exigem uma implantação separada antes de usar esse procedimento.

Na instalação nova, entre pelo navegador com usuário `backup_manager` e a senha aleatória exibida ao final do instalador. O sistema exige e-mail e senha nova (mínimo de 12 caracteres com maiúsculas, minúsculas, número e símbolo), encerra a sessão e pede login com esses dados. A senha inicial não é fixa nem gravada em arquivo. Se não a anotou, consulte o [procedimento de primeiro acesso](docs/INSTALL.md#perdeu-a-senha-antes-do-primeiro-acesso) para gerar outra antes de concluir o cadastro. Restrinja a porta HTTPS no firewall às suas origens até concluir essa troca. O certificado local fica em `/etc/backup-manager-v2/tls/`; `--resume` o reutiliza e não troca a chave.

A sessão do painel expira após 30 minutos sem interação. Um aviso aparece no último minuto e permite continuar conectado; o navegador encerra a sessão ao terminar o prazo. O instalador compila as views com o usuário da aplicação e só anuncia a instalação pronta depois de verificar os serviços, o receptor FTP, o login e o CSS no proxy interno e no HTTPS do host. As páginas e os arquivos estáticos do painel já fazem parte do checkout.

Se uma etapa falhar, corrija a causa e execute o mesmo comando com `--resume`. Depois do primeiro acesso, confira e ajuste a lista de origens em **Configurações → Origens permitidas no FTP**; o timer do host aplica as mudanças. Veja o [exemplo de preenchimento do firewall](docs/FTP_ACCESS_CONTROL.md#exemplo-de-preenchimento), com origem privada RFC 1918 e prefixo público ilustrativo.

Para mostrar país, bandeira e ASN dos IPs na Auditoria, o instalador reutiliza as bases `GeoLite2-Country.mmdb` e `GeoLite2-ASN.mmdb` já presentes em `/usr/share/GeoIP`. Em um servidor novo, forneça os dois arquivos locais com `--geoip-country-db` e `--geoip-asn-db`, ou um ZIP privado com ambos na raiz usando `--geoip-archive /caminho/GeoIP.zip`. O instalador copia as bases para `/usr/share/GeoIP` e as monta somente para leitura no container. Sem elas, a instalação continua e a Auditoria indica país e ASN não identificados. Mantenha as bases atualizadas e fora do Git; um ZIP não muda as regras de redistribuição da [MaxMind](https://www.maxmind.com/en/geolite/eula).

Após as migrations, o instalador cria as sete políticas padrão: **MikroTik SSH**, **Huawei SSH**, **FTP Geral**, **OLT-VSOL**, **A10 Backup do Sistema**, **ZTE OLT SSH** e **FiberHome OLT**. Elas usam os agendamentos e modos descritos no [guia de instalação](docs/INSTALL.md#politicas-criadas-na-instalacao). Nenhum equipamento, vínculo, credencial ou conta FTP é criado automaticamente. Em uma instalação existente, o seeder preserva as políticas já configuradas.

Para usar o backup A10 via SFTP, acrescente `--a10-sftp` na instalação nova. O instalador prepara a conta SFTP restrita no SSH do host e habilita o recurso nos containers. Por padrão, o A10 enviará ao IPv4 de `--ftp-destination`; se usar outro endereço alcançável pelo equipamento, informe `--a10-sftp-host ENDEREÇO`. Restrinja a porta SSH/TCP 22 às origens autorizadas. Cadastre o equipamento e sua credencial, depois vincule a política **A10 Backup do Sistema** já criada; o fluxo aceita o modelo e a versão homologados na [wiki A10](docs/WIKI_A10.md).

### 3. Conferir e preservar

```bash
sudo docker compose ps
sudo docker compose exec -T app php artisan system:recovery-check
sudo docker compose exec -T app php artisan engine:health
sudo systemctl status backup-manager-ftp-acl.timer
sudo bash scripts/system-backup.sh
```

Confirme login e certificado HTTPS. Confira as origens FTP iniciais no painel e o estado **Aplicada no firewall**; teste a conexão FTP a partir de uma origem autorizada e de uma não autorizada. Guarde a `APP_KEY` de `app/.env` em um cofre fora do servidor; faça cópia externa do dump de `database/backups/` e do volume de artefatos. O dump do banco sozinho não permite recuperação completa. Consulte [recuperação](docs/DISASTER_RECOVERY.md) e [atualização](docs/UPGRADE.md).

Para configurar uma segunda cópia, use **Configurações → Backup na nuvem · MEGA**. Escolha separadamente os backups dos equipamentos e os dados do painel; o sistema compacta e criptografa as cópias antes do envio. A cópia dos dados do painel é feita após a conexão e quando há alterações relevantes, sem gerar uma cópia diária idêntica. A restauração dos dados do painel usa um arquivo `.bmdb` baixado do MEGA e a `APP_KEY` original; os arquivos dos equipamentos são recuperados separadamente. Guarde a chave fora do servidor e consulte [recuperação](docs/DISASTER_RECOVERY.md). A integração OneDrive está suspensa e desativada por padrão.

---

<a id="versoes"></a>
## 🏷️ Versões e atualização

O código publicado é identificado por uma [tag de versão](https://github.com/TrevizamNetwork001/backup-manager-v2-/tags). Veja a versão do checkout em [`VERSION`](VERSION), o resumo no [histórico de versões](CHANGELOG.md), os detalhes no [checklist de produção](docs/RELEASE_CHECKLIST.md) e a [revisão de segurança de dezembro de 2026](docs/SECURITY_REVIEW_2026-12-18.md). Uma tag identifica o código; cada instalação precisa ser atualizada separadamente.

### Primeira atualização de uma instalação anterior à v2.6.22

Entre por SSH no servidor da instalação e execute:

```bash
cd /opt/backup-manager-v2
sudo git fetch https://github.com/TrevizamNetwork001/backup-manager-v2-.git refs/tags/v2.6.22:refs/tags/v2.6.22
sudo bash update.sh --tag v2.6.22 --preflight
sudo bash update.sh --tag v2.6.22
```

### Próximas atualizações

```bash
cd /opt/backup-manager-v2
sudo bash upgrade.sh
```

O menu lista as releases, permite escolher uma versão e executa a pré-verificação antes da atualização. Não exige token GitHub nos servidores dos clientes. O atualizador cria um backup do banco e pede confirmação antes de trocar o código. Preserve a `APP_KEY` e os arquivos de backup dos equipamentos separadamente: eles não entram no dump do banco. O repositório privado `backup-manager-updates` registra a release recomendada, mas não é necessário para usar o menu. Consulte o [procedimento completo](docs/UPGRADE.md) antes de atualizar uma instalação em produção.

<a id="bugs"></a>
## 🐛 Relatar um bug

Abra uma [nova issue](https://github.com/TrevizamNetwork001/backup-manager-v2-/issues/new/choose) usando o formulário **Relatar bug**. Informe a versão, o caminho da tela ou fluxo, o equipamento e modelo quando relevante, os passos para reproduzir, o resultado esperado e o observado. Pode anexar logs e capturas **sem senhas, tokens, IPs reais ou arquivos de backup**.

Para dúvidas de operação, comece pela [wiki do sistema](docs/WIKI_SISTEMA.md) e pelos [guias por equipamento](docs/WIKI_EQUIPAMENTOS.md). Para problemas de instalação, consulte [atualização](docs/UPGRADE.md), [recuperação](docs/DISASTER_RECOVERY.md) e [saúde da engine](docs/ENGINE_HEALTH.md).
