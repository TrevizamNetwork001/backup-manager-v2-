# Instalação em um servidor Linux novo

Este guia é para uma instalação nova do Backup Manager V2 em uma VM dedicada com Debian ou Ubuntu. Execute os comandos em um terminal com acesso `sudo`. O instalador precisa de `systemd`, `apt` e internet para baixar pacotes e imagens Docker. Para atualizar uma instalação em uso, siga o [guia de atualização](UPGRADE.md).

## 1. Prepare os endereços e o acesso à VM

Antes de começar, anote:

| Dado | O que informar | Exemplo |
| --- | --- | --- |
| URL do painel | Domínio ou IPv4 pelo qual você abrirá o painel, sempre com `https://` | `https://backup.exemplo.com` |
| Interface de rede | Interface da VM que recebe o tráfego FTP | `eth0` |
| IPv4 recebido pela VM | Endereço de destino do FTP **depois** de eventual NAT | `192.0.2.10` |
| IPv4 anunciado no FTP | Endereço que os equipamentos usarão para a conexão passiva; pode ser um IP público diferente do recebido pela VM | `198.51.100.10` |

Os IPs da tabela são exemplos; use os endereços reais da sua rede. O assistente sugere a interface e o IPv4 detectados na VM. Confira os valores antes de aceitá-los. Se usar um domínio para o painel, configure o DNS para apontar para o servidor. Reserve a porta HTTPS (443, ou a porta indicada na URL) no firewall externo para quem acessará o painel. O Nginx também usa a porta 80 para redirecionar HTTP para HTTPS.

## 2. Instale o Git e baixe o projeto

```bash
sudo apt-get update
sudo apt-get install -y git
sudo git clone https://github.com/TrevizamNetwork001/backup-manager-v2-.git /opt/backup-manager-v2
cd /opt/backup-manager-v2
```

O clone deve ser novo: não copie `.env`, `app/.env` nem dados de outra instância. O instalador exige exatamente o caminho `/opt/backup-manager-v2`. Ao executar `setup.sh` na branch padrão `main`, ele consulta as tags e seleciona a release estável mais recente. Se quiser instalar uma versão específica, selecione a tag publicada com `sudo git checkout NOME_DA_TAG` antes do próximo passo.

## 3. Execute o instalador guiado

```bash
sudo bash setup.sh
```

Responda às quatro perguntas exibidas no terminal:

1. **URL HTTPS do painel:** informe `https://SEU_DOMINIO` ou `https://IP_DA_VM`. Se precisar de outra porta HTTPS, acrescente `:PORTA`.
2. **Interface de rede do FTP:** confirme a interface sugerida ou digite a interface pela qual o FTP chega à VM.
3. **IPv4 recebido pela VM após NAT:** confirme o IPv4 sugerido ou informe o IPv4 de destino visto pelo servidor.
4. **IPv4 anunciado aos equipamentos no FTP:** aceite o IPv4 anterior se os equipamentos chegam por ele; se houver NAT para um IP público diferente, informe o IP público.

O `setup.sh` chama `install.sh`. O instalador prepara os pacotes necessários, Docker Engine e Compose, certificado HTTPS local quando você não fornece um próprio, segredos da instância, banco de dados, aplicação, migrações, serviços e Nginx. Aguarde a mensagem `Instalação pronta em ...` antes de abrir o painel. O instalador exibe a senha inicial **uma vez no terminal**; guarde-a para o primeiro acesso.

O modo guiado inicia o receptor FTP com quatro origens permitidas: `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16` e `100.64.0.0/10`. O assistente não pede os CIDRs durante a instalação. Confira a origem real após NAT no painel e ajuste a lista quando necessário.

### Políticas criadas na instalação

O instalador cadastra estas sete políticas ativas, com retenção inicial de 30 dias:

| Política | Agendamento inicial | Coleta |
| --- | --- | --- |
| Huawei SSH | Diária, 01:00 | SSH, conforme o tipo de equipamento Huawei vinculado |
| ZTE OLT SSH | Diária, 01:30 | SSH em OLT ZTE |
| MikroTik SSH | Diária, 02:00 | SSH em MikroTik |
| OLT-VSOL | Diária, 02:00 | SSH em VSOL |
| FiberHome OLT | Diária, 01:00 | Telnet com envio FTP comandado pela OLT |
| FTP Geral | Recebimento pelo equipamento | FTP, sem agendamento pelo Backup Manager |
| A10 Backup do Sistema | Manual | Backup completo A10 |

Os horários usam o fuso configurado na instância. As políticas não criam equipamentos, vínculos, credenciais ou contas FTP. Configure cada equipamento e teste a coleta antes de depender do agendamento; na FiberHome com envio FTP, crie também a conta FTP de backup.

## 4. Pós-instalação: primeiro acesso e FTP

1. Abra a URL mostrada ao final da instalação. O usuário inicial é `backup_manager` (com sublinhado). Use a senha aleatória exibida na mensagem `Primeiro acesso` ao fim do instalador. Não existe senha fixa, como `admin123`.
2. Cadastre seu e-mail e uma nova senha quando o painel pedir. A nova senha deve ter ao menos 12 caracteres, incluindo maiúscula, minúscula, número e símbolo. Depois, entre novamente com esses dados.
3. Vá a **Configurações → Origens permitidas no FTP** e confira os quatro CIDRs iniciais. Ajuste as origens conforme os endereços vistos pelo servidor após NAT. O timer do host aplica as mudanças. Veja o [exemplo de preenchimento](FTP_ACCESS_CONTROL.md#exemplo-de-preenchimento).
4. No firewall externo, libere FTP TCP 21 e 30000–30009 somente para essas origens. Libere a porta HTTPS para as origens que devem acessar o painel.

### Perdeu a senha antes do primeiro acesso?

Enquanto o cadastro inicial ainda não foi concluído, gere outra senha no próprio servidor:

```bash
cd /opt/backup-manager-v2
sudo docker compose exec -T app php artisan app:create-admin --bootstrap
```

O comando mostra a nova senha uma vez no terminal e substitui a anterior. Entre com `backup_manager` e essa senha; depois cadastre seu e-mail e a senha definitiva no painel. Não compartilhe a senha nem publique a saída do comando. Depois que o primeiro usuário for configurado, esse comando recusa renovar o acesso inicial.

Se o instalador gerar um certificado local, o navegador avisará que ele não é assinado por uma autoridade confiável. Confira o endereço e a impressão digital do certificado antes de aceitá-lo, ou instale sua CA interna nos computadores que acessarão o painel. Para usar um certificado próprio, veja as opções avançadas no [README](../README.md#instalacao).

## 5. Confira os serviços

Na pasta do projeto, rode:

```bash
sudo docker compose ps
sudo docker compose exec -T app php artisan system:recovery-check
sudo docker compose exec -T app php artisan engine:health
```

O instalador já verifica o login, o CSS e os serviços antes de anunciar que está pronto. Em instalação nova guiada, o serviço `ftp` deve estar ativo e a revisão inicial da lista deve aparecer como **Aplicada no firewall**.

## Se a instalação for interrompida

Na **mesma VM** e no mesmo checkout, rode:

```bash
cd /opt/backup-manager-v2
sudo bash setup.sh --resume
```

O `--resume` preserva a `APP_KEY` e os outros segredos da instância. Não use esse comando para criar outra instalação ou cliente. Se o `git clone` falhar porque a pasta `/opt/backup-manager-v2` já existe, confira se ela contém uma instalação antes de alterar ou remover qualquer arquivo.

## Opções avançadas

Para certificado TLS próprio, GeoIP, A10 SFTP ou liberação inicial de CIDRs FTP pela linha de comando, use o [`install.sh` com parâmetros](../README.md#instalacao). O comando `sudo bash setup.sh --preflight` valida os parâmetros do modo guiado sem alterar o host; ele precisa que `python3` e `openssl` já estejam instalados.
