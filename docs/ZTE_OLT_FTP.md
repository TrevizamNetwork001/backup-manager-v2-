# Backup FTP das OLTs ZTE C3xx (C320, C350 e C350M)

O procedimento FTP da C350 foi validado em campo. O envio FTP também foi testado na C350M e na C320; confirme os comandos com `?` no firmware instalado. A C320 teve o envio manual e a sintaxe do relógio conferidos na CLI. Os IDs de recebimentos e artefatos abaixo pertencem aos ensaios da C350. Para C650, use o [guia C650](WIKI_ZTE_C650.md); para C600/Titan, use o [guia C600/Titan](WIKI_ZTE_C600_TITAN.md). A CLI de agendamento é diferente da linha C3xx.

O procedimento C350 foi validado em 21/10/2026 em uma OLT identificada aqui como **OLT-EXEMPLO-C350**, com primeiro envio automático confirmado em 22/10/2026 e novo envio manual confirmado em 31/10/2026 após ajuste de NAT. A referência foi a página 46 de um PDF de treinamento ZTE guardado fora do repositório. Todos os nomes de equipamento, POP e conta neste guia são fictícios; datas, resultados e IDs históricos descrevem os testes realizados.

Para navegar entre os demais fabricantes, veja a [wiki de equipamentos](WIKI_EQUIPAMENTOS.md).

## Ajustar data, hora e fuso na C320

Na C320 testada em 12/12/2026, a ajuda da CLI confirmou `clock set HH:MM:SS mês dia ano` no modo privilegiado `ZXAN#`. O mês é uma abreviação em inglês (`jan`, `feb`, `mar`, ..., `dec`), seguida do dia e do ano. O formato numérico `MM-DD-YYYY` foi recusado nessa OLT. O [manual de configuração da C320](https://noname.com.ua/mediawiki/images/2/2a/Zxa10-c320-configuration-manual-cli-v2.pdf#page=27) apresenta a mesma sequência de ajuste e conferência.

**Exemplo fictício:** se uma referência confiável indicar 09:17 UTC em 15 de março de 2027 e a OLT estiver configurada em UTC:

```text
ZXAN#clock set 09:17:00 mar 15 2027
ZXAN#show clock
09:17:08  Mon  Mar 15  2027  UTC
```

Confira no `show clock` a **data**, a **hora** e o **fuso**. Os segundos podem avançar durante a digitação. Use a data e a hora reais, no fuso mostrado pela OLT. O comando `clock set` ajusta o relógio; ele não muda o fuso. Por isso, se a hora digitada era a hora do Brasil, mas `show clock` ainda termina em `UTC`, ajuste também o fuso antes de considerar o relógio correto.

Para operar em BRT/UTC-3, confira primeiro `clock timezone ?` e, se a CLI aceitar a sintaxe abaixo, execute:

```text
ZXAN#configure terminal
ZXAN(config)#clock timezone BRT -3
ZXAN(config)#exit
ZXAN#show clock
```

Na C320 observada, a mudança de UTC para BRT fez a **hora exibida recuar três horas**. O ajuste da hora local foi então aceito em `ZXAN#` com `clock set HH:MM:SS mês dia ano`; o `show clock` seguinte mostrou a hora corrigida e `BRT`. Portanto, compare o relógio com uma referência confiável **após** mudar o fuso e, se necessário, ajuste a hora no modo privilegiado:

**Exemplo fictício após configurar BRT:**

```text
ZXAN#clock set 10:20:00 mar 15 2027
ZXAN#show clock
10:20:05  Mon  Mar 15  2027  BRT
ZXAN#write
```

Substitua a hora e a data do exemplo pelos valores reais, usando o mês abreviado em inglês. Confirme que `show clock` apresenta a hora correta e `BRT` antes de validar o horário do backup automático.

<a id="procedimento-c350--exemplo"></a>

## Procedimento FTP da linha C3xx

### 1. Preparar o Backup Manager

1. Cadastre `OLT-EXEMPLO` como fabricante **ZTE**, plataforma **OLT**, usando o nome adequado no seu ambiente, e mantenha o equipamento ativo. O endereço de gerenciamento no cadastro pode continuar sendo o IP privado da OLT.
2. Em **Equipamentos → Ações → Política de backup**, escolha **Criar conta FTP**. Crie uma conta de finalidade **Backup**, vinculada à OLT, com usuário e senha próprios. Aguarde a conta ficar ativa e provisionada.
3. Volte à política do equipamento e associe uma política FTP Push ativa (por exemplo, **ZTE FTP**). O nome pode ser personalizado; a política precisa usar `ftp_push`, artefato de configuração e agendamento **manual** no Backup Manager. O horário do envio é controlado pela OLT.
4. Em **Configurações → Origens permitidas no FTP**, libere o IPv4 público de origem visto pelo servidor (após NAT) e confirme **Aplicada no firewall**. O destino `203.0.113.10` nos comandos é ilustrativo; use o host FTP exibido no painel. O FTP usa TCP **21** e portas passivas **30000–30009**. O IP de gerenciamento pode ser diferente do IP de origem do FTP.

Se a OLT estiver em um POP remoto, mantenha o IP privado de gerenciamento no cadastro e configure no roteador de saída do POP o NAT do tráfego FTP da OLT. Exemplo com endereços fictícios: OLT `10.0.0.10` → NAT de saída `198.51.100.20` → servidor FTP `203.0.113.10`. O servidor precisa ver como origem o endereço público do NAT, que deve estar na lista de origens permitidas. Não configure o mesmo IP público diretamente em duas OLTs; várias OLTs podem compartilhar um único IP público por NAT.

`OLT-EXEMPLO` é um nome fictício. Consulte usuário e senha no painel; eles não ficam nesta documentação. Substitua o IP, `<USUARIO_FTP>` e `<SENHA_FTP>` pelos dados reais ao executar os comandos abaixo.

### 2. Configurar e testar o envio manual na OLT

Os servidores de backup **manual** e **automático** são configurações separadas na ZTE. Configure o manual para testar a transferência:

```text
ZXAN#configure terminal
ZXAN(config)#file-server manual cfg server-index 1 ftp ipaddress 203.0.113.10 user <USUARIO_FTP> password <SENHA_FTP>
ZXAN(config)#end
ZXAN#write
ZXAN#show file-server manual-backup
ZXAN#manual-backup cfg
ZXAN#show auto-backup progress manual
```

O `show file-server manual-backup` deve mostrar `FileType: Cfg`, `ServerIndex: 1`, protocolo FTP, IP e usuário corretos. Não compartilhe a saída se ela exibir a senha. O teste inicial falhou com `connect server failed` porque somente o servidor **auto-backup** estava configurado. Após configurar o servidor manual, a C350 autenticou no FTP e enviou arquivos.

O `BackupStatus` da OLT e o número `SuccessFiles` devem ser conferidos junto com os **Recebimentos recentes** da conta FTP e os backups do equipamento no painel. No primeiro teste, a OLT informou `Initiate a FTP transfer failed` e mencionou `patch.cfg`, embora dois arquivos tenham chegado; esse resultado não comprova um envio completo de todos os arquivos esperados.

### 3. Configurar o backup automático diário

Configure também o servidor do envio automático. O exemplo abaixo agenda o primeiro disparo para **22/10/2026 às 00:45** pelo relógio da OLT e repete a cada **24 horas**:

```text
ZXAN#configure terminal
ZXAN(config)#file-server auto-backup cfg server-index 1 ftp ipaddress 203.0.113.10 user <USUARIO_FTP> password <SENHA_FTP>
ZXAN(config)#auto-backup period cfg 00:45:00 oct 22 2026 interval 24
ZXAN(config)#end
ZXAN#write
ZXAN#show file-server auto-backup
ZXAN#show auto-backup period configure
```

O comando `auto-backup period` só foi aceito em `ZXAN(config)#`; em `ZXAN#` retornou erro de sintaxe. O `write` terminou com `[OK]`. A saída de `show auto-backup period configure` indicou `cfg enable`, início em `2026-10-22 00:45:00` e intervalo de `24` horas. Log e imagem ficaram desativados. Isso confirma **configuração salva**, não o primeiro envio automático: depois das 00:45, consulte `show auto-backup progress period` e confira o arquivo no painel.

Para outros equipamentos, troque a data de início e confirme que o relógio e o fuso da OLT correspondem ao horário desejado. O Backup Manager não agenda esse FTP Push.

### 4. Nomes de arquivos e validação

Mesmo com `Path` vazio, a C350 criou subpastas no formato `ZXAN_<ENDERECO_DA_OLT>/<DATA_HORA>-cfg/` no FTP. O receptor percorre até dois níveis de pastas da conta de backup, identifica o equipamento pela conta FTP e aceita arquivos ZTE `.dat`, `.sav`, `.cfg` e `.zip`. Os diretórios criados pela OLT permanecem disponíveis para ela; os arquivos processados são movidos para o armazenamento de backups.

No teste de 21/10/2026, `startrun.dat` (429.803 bytes) e `startrun.sav` (429.682 bytes) ficaram **stored** nos recibos #194 e #195. As execuções #629 e #630 ficaram **succeeded**; `ArtifactStorage::verify()` confirmou tamanho e SHA-256 válidos nos artefatos #262 e #263. A análise de conteúdo registrada naquele momento ficou `unknown`. O analisador posterior reconhece algumas estruturas textuais da C350 e listas de patches, sem reanalisar automaticamente artefatos antigos; a integridade física não comprova restauração. A pasta do primeiro envio foi colocada em quarentena antes da correção do receptor; o recibo histórico #193 permanece como registro desse incidente. Os dois arquivos foram recuperados sem remover os originais da quarentena.

O primeiro disparo automático, em 22/10/2026 às 00:45 pelo relógio da OLT, enviou `startrun.dat`, `startrun.sav` e `patch.cfg`; os três arquivos foram armazenados. Em 31/10/2026, o agendamento e o teste manual retornaram `connect server failed` e nenhum arquivo chegou ao FTP. Na captura de rede do teste manual, os pacotes TCP/21 chegavam com origem privada; o servidor respondia, mas não recebia a confirmação da OLT. Após corrigir o NAT de saída do POP remoto, outro teste manual autenticou no FTP e enviou os três arquivos. Os recibos #283–#285 ficaram `stored`, as execuções #916–#918 ficaram `succeeded` e os artefatos #389–#391 passaram na verificação de tamanho e SHA-256. O intervalo esperado do FTP foi configurado em 24 horas no cadastro do equipamento para monitorar a chegada dos backups. O próximo envio automático ainda precisa ser observado.

Quando os três arquivos `startrun.dat`, `startrun.sav` e `patch.cfg` da mesma OLT chegam pelo FTP em até cinco minutos e estão disponíveis, o download de qualquer um deles no painel entrega um ZIP com o conjunto. Se a cópia de backups no Telegram estiver ativada, ela aguarda cinco minutos após o recebimento para reunir o trio e envia um único ZIP e uma única notificação. Os três artefatos originais continuam armazenados e verificados individualmente. Se o conjunto estiver incompleto após a espera, os arquivos disponíveis são enviados separadamente. Cópias já enviadas ao Telegram antes desta alteração não são agrupadas retroativamente.

Se a OLT mostrar `connect server failed`, confira primeiro se configurou o **file-server manual** para um teste manual, o destino FTP, a porta 21 e a origem liberada. Em POP remoto, confira também o NAT de saída e o caminho de retorno: se o servidor receber pacotes com origem privada sem rota de volta, a conexão TCP não se completa. Ping ao destino testa ICMP, não a conexão FTP. Se houver login e arquivos enviados nos logs do FTP mas o status final da OLT indicar falha, compare os nomes e quantidades com os recebimentos do painel.
