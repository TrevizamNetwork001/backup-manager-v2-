# Backup FTP da OLT ZTE C650

**Modelo deste procedimento:** ZTE C650. O envio manual e ZIPs recebidos tiveram integridade válida; o envio no horário diário ainda precisa ser observado. Para C600/Titan, use o [guia separado](WIKI_ZTE_C600_TITAN.md). Para C320/C350/C350M, use o [guia C3xx](ZTE_OLT_FTP.md). Não copie os comandos de agendamento entre essas linhas. Nos passos abaixo, `OLT-EXEMPLO` e `olt-exemplo` são nomes fictícios.

## Antes de acessar a OLT

1. Cadastre `OLT-EXEMPLO` como **ZTE / OLT** e associe ao POP correto. Use o nome adequado no seu ambiente. Deixe equipamento e política **ZTE FTP** ativos. A política usa `ftp_push/config/manual`; o campo “manual” significa que o Backup Manager apenas recebe, pois o horário é controlado pela OLT.
2. Crie uma conta FTP **Backup** exclusiva para essa OLT e aguarde o provisionamento. `olt-exemplo` é apenas um usuário ilustrativo. Leia usuário e senha atuais em **Contas FTP → conta → Mostrar acesso FTP**; use a credencial da mesma conta na OLT.
3. Em **Configurações → Origens permitidas no FTP**, libere o IP público de saída da OLT visto pelo servidor. O destino `203.0.113.10` abaixo é ilustrativo; use o host exibido no painel. O FTP usa TCP 21 e portas passivas TCP 30000–30009. O IP de gerenciamento da OLT pode ser diferente do IP que chega ao FTP.

## 1. Conferir relógio e fuso

```text
ZXAN#show clock
ZXAN#configure terminal
ZXAN(config)#clock timezone BRT -3
ZXAN(config)#exit
ZXAN#show clock
ZXAN#write
```

`clock timezone BRT -3` configura o rótulo e o deslocamento **BRT/UTC-3**; confirme a sintaxe com `clock timezone ?` no firmware instalado. Confira **a hora e o fuso** após o comando, porque a hora exibida pode mudar.

Compare sempre `show clock` com uma referência confiável para o mesmo instante. Se a hora continuar incorreta depois de ajustar o fuso, confira `clock set ?` e acerte o relógio no modo privilegiado `ZXAN#` conforme a sintaxe do firmware. A sincronização NTP ainda não foi validada; confira periodicamente se a hora permanece correta. O agendamento `auto-write everyday 00:30:00` usa o relógio exibido pela OLT: com hora e fuso corretos, `00:30 BRT` corresponde a `03:30 UTC`. Após o ajuste, observe um novo recebimento no horário local programado para confirmar o ciclo automático.

### Se a hora ou a data também estiver errada

O comando de fuso acima não substitui o ajuste do relógio. Compare a hora exibida com uma referência confiável e, **somente se estiver errada**, use `clock set` em `ZXAN#` (fora de `config`). Confira primeiro a sintaxe aceita pelo firmware:

```text
ZXAN#clock set ?
ZXAN#show clock
```

Use apenas a forma exibida por `clock set ?` na C650 e depois confirme data, hora e fuso com `show clock`. Salve com `write` se tiver alterado o relógio.

## 2. Configurar o destino e o horário diário

Substitua o IP, o usuário e a senha no terminal da OLT pelos dados da conta no painel. A sintaxe corresponde à configuração observada na C650; confirme as opções com `?` se a versão for diferente. A opção `zip` faz a OLT enviar o arquivo compactado, que o Backup Manager aceita para ZTE.

```text
ZXAN#configure terminal
ZXAN(config)#startrun backup-to server 203.0.113.10 transport-type ftp username olt-exemplo password <SENHA_FTP> zip
ZXAN(config)#auto-write everyday 00:30:00
ZXAN(config)#end
ZXAN#write
```

Não acrescente uma pasta remota para a conta desta instalação: cada conta FTP tem sua própria raiz. Não copie a linha real com senha, nem o valor `encrypted` mostrado pela configuração, para a documentação. `write` salva a configuração e pode gerar um envio fora do horário diário; esse envio não prova que o agendamento executará às 00:30.

Na C650, `startrun backup-to` define o destino FTP e `auto-write everyday` define o horário da gravação automática. Essa sequência não mostra um comando separado para agendar apenas o FTP em outro horário.

## 3. Conferir o que ficou salvo

```text
ZXAN#show clock
ZXAN#show running-config oam
ZXAN#show auto-write
ZXAN#show startrun-backup history
```

Na saída de `show running-config oam`, procure `auto-write everyday` com o horário desejado (por exemplo, `00:30:00`) e a linha `startrun backup-to` com o IP e usuário reais da conta FTP. Antes de compartilhar a saída, oculte toda a parte da credencial. `show auto-write` informa o histórico de gravação **local**. `show startrun-backup history` é a consulta da transferência remota; na primeira consulta de 22/10 ela não apresentou linhas.

Na C650 homologada, `show auto-backup` não forneceu o agendamento esperado. Os comandos `file-server` e `auto-backup period` do [procedimento C3xx](ZTE_OLT_FTP.md#procedimento-ftp-da-linha-c3xx) são de outra família de CLI.

## 4. Teste manual de transporte

Depois de salvar a configuração, faça o teste direto no modo privilegiado, substituindo IP, usuário e senha:

```text
ZXAN#copy ftp root: /datadisk0/DATA0/startrun.dat //203.0.113.10/startrun.dat@olt-exemplo:<SENHA_FTP>
```

O resultado esperado na OLT é `Put file successfully`, seguido no painel por **Envios FTP da OLT → Armazenado**, uma execução **FTP recebido → Concluído** e um artefato íntegro. Esse comando coloca a senha na linha digitada; evite capturar ou compartilhar a linha completa. Um teste manual anterior com `startrun.dat` gerou recibo #206, execução #660 e artefato #277.

## 5. Validar o ZIP e o envio automático

O envio da C650 com `zip` produz nomes `ZXAN_<data-hora>.zip`. Na validação de 22/10, os recibos #209 e #210 ficaram `stored`, as execuções #662 e #663 `succeeded`, e os ZIPs passaram em tamanho, SHA-256 e CRC. Eles foram enviados às 10:10 e 10:13 BRT, fora do horário diário.

No próximo ciclo das **00:30 BRT**, compare o `show startrun-backup history` com **um novo** recebimento da conta FTP da OLT (chamada `olt-exemplo` neste roteiro) e seu artefato. Só esse ciclo confirma o agendamento. O Backup Manager armazena o ZIP original; a análise interna da configuração C650 ainda aparece como **não reconhecida** e não equivale a teste de restauração.

## Se algo faltar

| Sinal | Conferência |
| --- | --- |
| Conta pronta, sem arquivo | Destino e credencial na OLT, IP de origem permitido, porta 21 e portas passivas, relógio e histórico de `startrun-backup`. |
| Arquivo em quarentena por `missing_backup_policy` | Associe uma política FTP Push ativa ao equipamento. Na conta FTP, use **Reprocessar arquivos** se quiser recuperar os envios antigos. Confira o resultado; arquivos que não puderem ser identificados com segurança permanecem em quarentena. |
| `invalid_file` | Confira extensão e nome; `.dat`, `.sav`, `.cfg` e `.zip` são aceitos para ZTE. |
| `show auto-write` mostra `success`, sem recibo | A gravação local ocorreu; investigue a etapa FTP em `show startrun-backup history` e no servidor. |

## Evidências da homologação C650

Os nomes **OLT-EXEMPLO-C650**, **POP-EXEMPLO** e `olt-exemplo-c650` abaixo são fictícios. Os IDs e resultados identificam os ensaios históricos.

| Etapa | Evidência e resultado |
| --- | --- |
| Cadastro | OLT-EXEMPLO-C650, ZTE C650, POP-EXEMPLO, equipamento #15; conta FTP `olt-exemplo-c650` #18 ativa e provisionada; política **ZTE FTP** #11, método `ftp_push`, associação ativa #24. |
| Relógio | Fuso BRT configurado, `clock set` executado em `ZXAN#` e `write` concluído. NTP não validado. |
| Envio manual | `copy ftp` enviou `startrun.dat` (4.703.052 bytes). Recibo #206 `stored`, execução #660 `succeeded`, artefato #277 criado. |
| ZIP da OLT | Após `write`, chegou um ZIP de 311.724 bytes. O recibo #207 entrou em quarentena com `invalid_file` porque `.zip` ainda não era aceito para ZTE. O original foi preservado e passou na verificação de CRC. |
| Correção e recuperação | O receptor passou a aceitar `.zip`; uma cópia preservada foi reprocessada. Recibo #208 `stored`, execução #661 `succeeded`, artefato #278 com tamanho e SHA-256 válidos. O recibo #207 permanece no histórico. |
| Novos envios | Recibos #209 e #210 `stored`, execuções #662 e #663 `succeeded`, artefatos #279 e #280 válidos. Os ZIPs chegaram fora do horário diário. |
| Análise e restauração | A análise interna do `.dat` e do ZIP ficou `unknown`. Ainda não houve teste de restauração na OLT. |
| Envio diário | `auto-write everyday 00:30:00` e `startrun backup-to` via FTP estavam salvos. O histórico de gravação local não comprova a transferência FTP no horário agendado. |
