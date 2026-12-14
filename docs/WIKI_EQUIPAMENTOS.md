# Equipamentos por fabricante

Escolha primeiro a **plataforma** e o **modelo**, depois o método de backup. OLTs, roteadores, switches e firewalls usam comandos diferentes mesmo quando aparecem sob o mesmo fabricante. Todos os endereços públicos usados nos exemplos dos guias devem vir das faixas reservadas para documentação.

## OLTs

| Fabricante e modelo | Método | Guia | Limite de homologação |
| --- | --- | --- | --- |
| ZTE C650 | FTP Push | [C650 por FTP](WIKI_ZTE_C650.md) | Comandos e envios manuais/ZIP validados; confirmar ciclo diário no equipamento |
| ZTE C600 e Titan | FTP Push | [C600/Titan por FTP](WIKI_ZTE_C600_TITAN.md) | Ensaios parciais; conferir a sintaxe do firmware antes de configurar |
| ZTE C320, C350 e C350M | FTP Push | [Linha C3xx por FTP](ZTE_OLT_FTP.md) | Procedimento principal validado na C350; C320 tem relógio próprio |
| ZTE C3xx/C6xx/Titan | SSH Pull | [OLTs ZTE por SSH](WIKI_ZTE_SSH.md) | Driver comum; testar prompt e artefato em cada modelo |
| Huawei MA5800 | FTP Push ou SSH Pull | [OLT Huawei](WIKI_HUAWEI_OLT.md) | MA5800 validada em campo; FTP e SSH são fluxos separados |
| Huawei MA5680T, MA5600V800R018C10 SPH102 | SSH Pull ou FTP Push | [MA5680T](WIKI_HUAWEI_MA5680T.md) | SSH e FTP manual validados; FTP diário configurado, primeiro ciclo e restauração pendentes |
| Outros Huawei MA56xx | SSH Pull como referência | [OLT Huawei](WIKI_HUAWEI_OLT.md) | Validar coleta completa em cada modelo e firmware |
| FiberHome AN5116-06, V104R002 | Telnet Pull ou Telnet + FTP | [FiberHome AN5116-06](WIKI_FIBERHOME_OLT.md) | Ambos os modos homologados por execução manual na OLT; agendamento ainda não testado |
| VSOL V1600GT | SSH Pull | [VSOL V1600GT](WIKI_VSOL_OLT.md) | FTP desse modelo falhou em campo e está bloqueado no cadastro |

## Equipamentos de rede

| Fabricante e família | Método | Guia | Limite de homologação |
| --- | --- | --- | --- |
| Huawei VRP: switch, roteador e BNG | FTP Push ou SSH Pull | [Huawei VRP de rede](WIKI_HUAWEI_VRP.md) | Não usar comandos de OLT Huawei; confirmar a CLI no firmware |
| MikroTik RouterOS 6/7 | FTP Push de `.rsc` ou SSH Pull | [MikroTik](WIKI_MIKROTIK.md) | O formato binário `.backup` não é aceito pela política FTP |
| Hillstone StoneOS | FTP Push de configuração | [Hillstone](WIKI_HILLSTONE.md) | Envio depende da configuração salva no equipamento |
| A10 Thunder/ACOS | SSH de controle e envio SFTP | [A10](WIKI_A10.md) | Fluxo próprio de backup completo |

## Escolher o fluxo

**SSH Pull:** o Backup Manager inicia a conexão com o IP de gerenciamento e a porta da credencial. Cadastre a credencial, teste o acesso, confira a chave SSH, associe a política compatível e execute um backup manual. O sucesso exige execução concluída e artefato íntegro. Se houver NAT no caminho, consulte [SSH com NAT](SSH_NAT.md).

**FTP Push:** o equipamento inicia o envio ao Backup Manager. Crie uma conta FTP Backup exclusiva, vincule a política FTP do fabricante, cadastre no painel o IPv4 de origem visto pelo servidor após NAT e configure o destino e a agenda **no equipamento**. Confirme um novo recebimento armazenado, execução concluída e artefato íntegro. Um envio manual comprova o transporte; observe um ciclo no horário programado para validar a agenda. Consulte [controle de origens FTP](FTP_ACCESS_CONTROL.md).

**Telnet Pull para FiberHome:** o Backup Manager abre a sessão Telnet, entra em `Admin#` e coleta a configuração salva com `show startup-config`. Cadastre e teste a credencial Telnet antes de associar a política. Confira a execução e a integridade do artefato. Consulte o [guia FiberHome](WIKI_FIBERHOME_OLT.md).

**A10:** use somente o [guia A10](WIKI_A10.md), pois SSH de controle e SFTP de arquivo formam uma integração específica.

Não transfira comandos entre as linhas ZTE C3xx e C6xx/Titan, entre Huawei OLT e Huawei VRP de rede ou entre modelos VSOL. Quando um guia informa validação parcial, confirme o comando com `?` no firmware e teste o arquivo antes de agendar.

## Pré-requisitos comuns

1. Confirme fabricante, plataforma, modelo, POP e política no painel.
2. Confira que o equipamento ou servidor alcança o outro lado conforme o método escolhido.
3. Valide o arquivo recebido, não apenas a mensagem de sucesso da CLI.
4. Mantenha credenciais fora de páginas, tickets e capturas.

## Instalação, configurações e procedimentos

A instalação do sistema fica em [Instalação](INSTALL.md), a mudança de versão em [Atualização](UPGRADE.md) e os procedimentos gerais em [Wiki do Backup Manager](WIKI_SISTEMA.md). Esta página trata somente da escolha do guia de equipamento.

Procedimento geral: [troca entre SSH e FTP](FTP_SSH_METHOD_SWITCH.md).
