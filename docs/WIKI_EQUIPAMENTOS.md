# Wiki de backup por equipamento

Esta é a entrada dos procedimentos de campo do Backup Manager V2. Cada página separa **configuração no equipamento**, **preparação no painel**, **teste** e **critério de sucesso**. Use a página do modelo e firmware reais; comandos de uma família não devem ser aplicados a outra.

Os IPs `192.0.2.0/24`, `198.51.100.0/24` e `203.0.113.0/24` e os nomes abaixo são fictícios. Antes de executar comandos, substitua IP, nome do equipamento, usuário FTP, senha e horário pelos valores do seu ambiente e confira o destino no painel.

| Tipo | Nome de exemplo no cadastro |
| --- | --- |
| Site / POP | `POP-EXEMPLO` |
| OLT ZTE, Huawei ou VSOL | `OLT-EXEMPLO` |
| Switch | `SW-EXEMPLO` |
| Roteador ou BNG | `RTR-EXEMPLO` ou `BNG-EXEMPLO` |
| MikroTik | `MK-EXEMPLO` |
| A10 | `A10-EXEMPLO` |
| Hillstone CGNAT | `CGNAT-EXEMPLO` |

| Família | Método no Backup Manager | Quem inicia o backup | Guia |
| --- | --- | --- | --- |
| ZTE C650 / C600 / Titan | FTP Push ou SSH Pull de configuração | OLT no FTP; Backup Manager no SSH | [Configurar ZTE C6xx / Titan](WIKI_ZTE_C650.md) |
| ZTE C320 / C350 / C350M | FTP Push ou SSH Pull de configuração | OLT no FTP; Backup Manager no SSH | [Configurar linha C3xx](ZTE_OLT_FTP.md) · [Relógio da C320](ZTE_OLT_FTP.md#ajustar-data-hora-e-fuso-na-c320) |
| Huawei MA5800 / MA56xx OLT | FTP Push ou SSH Pull de configuração | OLT no FTP; Backup Manager no SSH | [Configurar Huawei OLT](WIKI_HUAWEI_OLT.md) |
| Huawei VRP, switch, roteador e BNG | FTP Push ou SSH Pull, conforme a política ativa | Equipamento no FTP; Backup Manager no SSH | [Configurar Huawei de rede](WIKI_HUAWEI_VRP.md) |
| MikroTik RouterOS 6/7 | FTP Push de `.rsc` ou SSH Pull | RouterOS no FTP; Backup Manager no SSH | [Configurar MikroTik](WIKI_MIKROTIK.md) |
| VSOL V1600GT OLT | SSH Pull | Backup Manager | [Configurar VSOL](WIKI_VSOL_OLT.md) |
| A10 Thunder TH1040 / ACOS P14 | SSH de controle + envio SFTP | Backup Manager inicia; A10 transfere | [Configurar A10](WIKI_A10.md) |
| Hillstone SG-6000-E5760P / StoneOS 5.5 | FTP Push de configuração | StoneOS após mudança salva | [Configurar Hillstone](WIKI_HILLSTONE.md) |

## Regra comum de validação

Ao criar uma política, defina **Fabricante** e **Tipo de equipamento** para que ela apareça apenas nos equipamentos compatíveis ao vincular. Uma política de uso geral, sem esses campos, aparece para todos os fabricantes/tipos que suportem o método; o servidor ainda valida as exigências técnicas do método. A política Huawei SSH de rede atende roteadores e switches; a Huawei OLT SSH atende somente OLTs Huawei.

1. Confirme no painel que o equipamento está ativo, associado ao POP correto e à política compatível. Para FTP, a conta própria do equipamento deve estar ativa e provisionada; confira também a origem permitida no firewall.
2. Execute um teste ou aguarde o envio, conforme a página do equipamento.
3. Confirme **novo recebimento armazenado** quando houver FTP, **execução concluída** e **artefato disponível e íntegro**. Uma mensagem de sucesso apenas na CLI não comprova armazenamento no Backup Manager.
4. Para homologar uma agenda, observe um envio no horário/intervalo configurado. Um teste manual demonstra o transporte, mas não comprova o agendamento.

Credenciais não pertencem à wiki, a tickets ou a capturas da configuração. Consulte a conta no painel e o procedimento da família antes de alterar senhas.

O catálogo de fabricantes também contém marcas sem procedimento de coleta homologado nesta V2. A possibilidade de cadastrar o equipamento não significa que exista um driver de backup. Registre modelo, firmware, método e um envio real antes de publicar um novo guia como operacional.

Para ZTE via SSH, use uma única política **ZTE SSH** (`ssh_pull`, artefato `config`) para qualquer modelo ZTE OLT. O motor abre uma sessão SSH com chave confiada, executa `terminal length 0` e `show running-config` no prompt privilegiado `#`, e exige o retorno do prompt antes de salvar. A C650 não inclui uma linha final `end` nessa saída. O operador confirmou os comandos manualmente na C350M e na C600. Em uma C650 de campo, a execução SSH #2005 concluiu e o artefato #913 passou na verificação de tamanho e SHA-256 em 05/12/2026. A política continua manual; um agendamento diário ainda precisa ser observado separadamente. O backup SSH é textual e não substitui o arquivo binário enviado por FTP quando este é necessário para restauração.

## Histórico e detalhes técnicos

- [Homologação de campo](FIELD_HOMOLOGATION.md)
- [FTP e SSH: troca segura de método](FTP_SSH_METHOD_SWITCH.md)
- [Controle de origem FTP](FTP_ACCESS_CONTROL.md)
- [SSH Pull quando o servidor de backup usa NAT](SSH_NAT.md)
- [Alterações de 22/10/2026](CHANGES_2026-10-22.md)
