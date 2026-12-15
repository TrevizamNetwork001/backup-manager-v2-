# Catálogo de consultas Huawei S67xx

Passe o nome com `--query`. O leitor executa somente os comandos `display` abaixo, após identificar a versão. A sintaxe foi aceita no S6730-H48X6C V200R019C10SPC500 testado; modelos e versões diferentes podem responder de outra forma.

| Consulta | Comando | Uso |
| --- | --- | --- |
| `version`, `device` | `display version`, `display device` | VRP, modelo e placas |
| `cpu`, `memory`, `temperature` | `display cpu-usage`, `display memory-usage`, `display temperature all` | Recursos e sensores |
| `fan`, `power`, `alarms` | `display fan`, `display power`, `display alarm active` | Ventilação, alimentação e alarmes ativos |
| `interfaces`, `interface-descriptions` | `display interface brief`, `display interface description` | Estado e identificação de portas |
| `eth-trunk`, `stp` | `display eth-trunk`, `display stp brief` | Agregação e spanning tree |
| `vlans`, `port-vlans` | `display vlan`, `display port vlan` | VLANs e associação de portas |
| `lldp`, `ip-interfaces`, `routes` | `display lldp neighbor brief`, `display ip interface brief`, `display ip routing-table` | Vizinhos e roteamento; podem expor topologia |
| `stack`, `stack-configuration`, `stack-ports` | `display stack`, `display stack configuration`, `display stack port` | Estado e configuração observada do stack |
| `mac-flapping` | `display mac-address flapping` | Indícios de movimento de MAC |
| `acl`, `traffic-policies`, `dhcp-snooping`, `snmp-version` | `display acl all`, `display traffic policy user-defined`, `display dhcp snooping`, `display snmp-agent sys-info version` | Estado de recursos; saída pode conter detalhes operacionais |
| `interface`, `interface-errors`, `transceiver` | `display interface <PORTA>`, `display counters error interface <PORTA>`, `display transceiver interface <PORTA> verbose` | Detalhe, erros e óptica; exige `--interface` |
| `eth-trunk-id` | `display eth-trunk <ID>` | Membros de um grupo; exige `--trunk` |
| `vlan-id` | `display vlan <ID>` | Detalhe de uma VLAN; exige `--vlan` |

`--interface` aceita uma porta física como `10GE1/0/1`, `GigabitEthernet0/0/1` ou `XGigabitEthernet0/0/1`. `--trunk` aceita 0 a 4096; `--vlan` aceita 1 a 4094. Escolha IDs existentes antes de consultar. O programa não aceita uma linha de comando livre.

`display stack topology` e `display port-security` foram rejeitados no firmware testado e ficaram fora do catálogo. `display current-configuration`, comandos com senha/community e exemplos de alteração da [referência de origem](https://github.com/clfigueiredo/hermes-infra-skills/tree/main/.hermes/skills/forumtelecom/huawei-s67xx-switch-ops) também ficaram fora do leitor. Consulte a [validação real](validacao-real.md) para os limites da bateria.
