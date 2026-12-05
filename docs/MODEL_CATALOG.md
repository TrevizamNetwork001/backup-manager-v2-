# Sugestões de modelos no cadastro de equipamentos

O campo **Modelo** aceita digitação livre. Selecione **Tipo** e **Fabricante** para ver apenas os modelos dessa combinação. Por exemplo, Huawei + OLT mostra OLTs, sem switches; MikroTik + Switch mostra a linha CRS; MikroTik + Roteador e a busca por `CCR1036` mostram as variantes da família. Clique em uma sugestão ou use as setas e Enter; se o modelo não estiver na lista, continue digitando e salve normalmente.

O catálogo fica em `app/config/device_models.php` e cobre todos os fabricantes oferecidos no painel. Modelos já cadastrados na instância aparecem em **Já cadastrados** quando pertencem a uma combinação de fabricante e tipo presente no catálogo, sem criar uma tela pública de manutenção. A sugestão não altera o método de backup, a compatibilidade ou a validação do fabricante.

**Tipo** descreve a classe do equipamento; **Função** descreve o uso na rede. Por exemplo, A10 + Firewall + CGNAT, Hillstone + Firewall + CGNAT ou Cisco ASR + Roteador + CGNAT. A função não muda o catálogo nem o método de backup. Alguns modelos práticos aparecem sob mais de um tipo, como A10 e MikroTik CCR em Firewall e Roteador. A família MikroTik hEX/750, RB3011/RB4011 e os switches CRS3xx também constam no catálogo.

Para **VSOL + OLT**, o catálogo inclui modelos GPON e EPON. A V-Sol Brasil lista a GPON V1600G1 como descontinuada; as EPON V1600D4-L e V1600D16 aparecem em documentação mais antiga e foram agrupadas em **Linhas anteriores**, sem afirmar que seu suporte terminou. Para **FiberHome + OLT**, há modelos AN6000 em **Modelos atuais** e a família AN5000 em **Linhas anteriores**. O aviso de ciclo de vida da FiberHome deve ser consultado para cada placa e variante AN5000.

Para a linha **Multilaser PRO by ZTE**, cadastre o fabricante **ZTE**. O catálogo Multilaser PRO de 2020 relaciona as OLTs ZXA10 C320 (código comercial RE884), C350 (RE896) e C300 (RE887), além dos switches ZXR10 5960-32DL (RE950) e 5960-64DL (RE951). As OLTs aparecem ao selecionar **Tipo: OLT**; os ZXR10, em **Tipo: Switch**. Esses itens estão em **Linhas anteriores** por virem de catálogo histórico, sem declaração de fim de suporte ou de venda para cada modelo. A escolha do modelo não altera o mecanismo de backup.

Para **Datacom**, o tipo **OLT** oferece as linhas DM4610, DM4611, DM4612, DM4615, DM4616 (XGS-PON) e DM4618, incluindo variantes de portas. O tipo **Switch** oferece as famílias de acesso, agregação e LAN listadas no catálogo público da Datacom, incluindo DM4350, DM4372, DM4770 e DM4780. O nome do modelo serve para identificação; funções de switching de uma OLT não a transformam em equipamento do tipo Switch no cadastro.

Para **Juniper**, o catálogo oferece sugestões apenas em **Roteador** (família MX). Outros tipos e modelos continuam aceitos por digitação livre, sem sugestões automáticas.

**Modelos atuais** significa que a linha foi encontrada em documentação ou catálogo público consultado em 05/12/2026. **Linhas anteriores** reúne famílias mais antigas e modelos com fim de venda conhecido. Essas etiquetas não comprovam disponibilidade comercial, suporte ou fim de vida de cada SKU e país; confirme esses pontos com o fabricante antes de comprar ou substituir equipamento.

## Referências do catálogo inicial

| Fabricante | Referência pública do fabricante |
| --- | --- |
| A10 Networks | [Thunder Series](https://documentation.a10networks.com/docs/Install/Hardware/thunder-series-installations/), [Thunder CGN](https://www.a10networks.com/wp-content/uploads/A10-DS-Thunder-CGN-Physical-Appliance-Specifications.pdf), [ciclo de vida](https://support.a10networks.com/support/axseries/a10-product-lifecycle-policy) |
| C-DATA | [Linha OLT](https://www.cdatatec.com/products/cdata-olt/) |
| Cisco | [Catalyst 9000](https://www.cisco.com/site/us/en/products/networking/switches/catalyst-9000-switches/index.html), [ASR 1000 e CGN](https://www.cisco.com/c/en/us/products/collateral/routers/asr-1000-series-aggregation-services-routers/guide-c07-731639.html), [fim de venda e suporte](https://www.cisco.com/c/en/us/support/eol/index.html) |
| Datacom | [catálogo de produtos (OLTs e switches)](https://datacom.com.br/pt/produtos/todos), [DM4610](https://datacom.com.br/pt/produtos/gpon/dm4610-4gpon), [DM4370](https://datacom.com.br/pt/produtos/switches/dm4370) |
| FiberHome | [AN6000](https://en.fiberhome.com/AN6000Series.html), [ciclo de vida AN5000](https://en.fiberhome.com/productnotice/20250721/47386.html) |
| Hillstone | [E-Series](https://www.hillstonenet.com/wp-content/uploads/Hillstone_NGFW_E-Series_5.5R2_EN.pdf), [E-Pro](https://www.hillstonenet.com/products-edge-protection-e-pro-ngfw/) |
| Huawei | [MA5800](https://carrier.huawei.com/en/products/fixed-network/access/OLT/smart-ng-olt-ma5800) |
| Intelbras | [OLT 8820 I](https://www.intelbras.com/pt-br/ajuda-download/download/olt-8-portas-gpon-olt-8820-i), [OLT 4840 E](https://www.intelbras.com/en/olt-4-port-epon-and-8-port-gigabit-ethernet-olt-4840-e) |
| Juniper | [SRX Series](https://www.juniper.net/us/en/products/security/srx-series.html/), [ciclo de vida EX](https://support.juniper.net/support/eol/product/ex_series/) |
| MikroTik | [Roteadores Ethernet](https://manual.mikrotik.com/hardware/ethernet-routers/), [Switches CRS](https://manual.mikrotik.com/hardware/switches/), [hEX/750](https://mikrotik.com/product/RB750Gr3), [RB3011](https://mikrotik.com/product/RB3011UiAS-RM), [RB4011](https://mikrotik.com/product/rb4011igs_rm) |
| Parks | [Guia de OLTs](https://www.parks.com.br/es/guia-instalacao-olt-gpon-fiberlink-parks) |
| Ubiquiti | [UISP Wired](https://techspecs.ui.com/uisp/wired), [Gateway Pro](https://techspecs.ui.com/unifi/cloud-gateways/uxg-pro) |
| VSOL | [OLT GPON e EPON](https://www.vsolcn.com/products/olt), [V1600G1 descontinuada no Brasil](https://www.vsolbr.com.br/categoria-produto/descontinuados/), [datasheet V1600D4-L](https://www.vsolcn.com/wp-content/uploads/2023/03/V1600D4-L-Datasheet-V1.3-EN.pdf), [datasheet V1600D16](https://es.vsolcn.com/wp-content/uploads/2023/03/V1600D16-Datasheet-V1.3-EN-1.pdf) |
| ZTE | [ZXA10 C650](https://www.zte.com.cn/global/home_and_enterprise/campus_network/zxa10_c650.html), [ZXA10 C600](https://www.zte.com.cn/global/home_and_enterprise/campus_network/zxa10_c600.html), [catálogo Multilaser PRO by ZTE (2020)](https://mkt.multilaser.com.br/emkt/mkt/2020/INSTITUCIONAL/catalogos/catalogo_multilaser_pro.pdf), [ZXR10 5960](https://www.zte.com.cn/global/product_index/ip_network_en/item03_en/zxr10-5960/zxr10_5960.html) |

O catálogo é uma lista inicial de sugestões, não um inventário exaustivo de todos os SKUs. Para ampliar ou corrigir uma linha, edite `app/config/device_models.php`, revise a fonte e publique uma nova versão. Modelos personalizados continuam aceitos no formulário.
