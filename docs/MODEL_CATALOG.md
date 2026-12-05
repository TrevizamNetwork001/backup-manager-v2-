# Sugestões de modelos no cadastro de equipamentos

O campo **Modelo** aceita digitação livre. Selecione **Tipo** e **Fabricante** para ver apenas os modelos dessa combinação. Por exemplo, Huawei + OLT mostra OLTs, sem switches; MikroTik + Switch mostra a linha CRS; MikroTik + Roteador e a busca por `CCR1036` mostram as variantes da família. Clique em uma sugestão ou use as setas e Enter; se o modelo não estiver na lista, continue digitando e salve normalmente.

O catálogo fica em `app/config/device_models.php` e cobre todos os fabricantes oferecidos no painel. Modelos já cadastrados na instância aparecem em **Já cadastrados** quando pertencem a uma combinação de fabricante e tipo presente no catálogo, sem criar uma tela pública de manutenção. A sugestão não altera o método de backup, a compatibilidade ou a validação do fabricante.

## Panorama dos 13 fabricantes — 05/12/2026

| Fabricante | Tipos com sugestões | Referência e limite da revisão |
| --- | --- | --- |
| A10 Networks | Firewall, Roteador | Thunder; fim de venda verificado para as linhas movidas para anteriores. Variantes e datas dependem do SKU. |
| C-DATA | OLT | Mini, pizza-box, combo, modular e externa do catálogo global. Módulos ópticos OLT não são equipamentos sugeridos. |
| Cisco | Switch, Roteador | Catalyst e Nexus em Switch; ASR 1000 em Roteador. Os ASR 1000 listados já têm aviso de fim de venda. |
| Datacom | OLT, Switch | Famílias GPON/XGS-PON e switches de acesso, agregação e EDD; variantes específicas podem faltar. |
| FiberHome | OLT | AN6000 atuais e AN5000/AN5xxx anteriores; ciclo de vida varia por placa e variante. |
| Hillstone | Firewall | Modelos E/E-Pro listados em anteriores devido ao aviso de fim de venda da série. |
| Huawei | OLT, Roteador, Switch | MA5800/MA5600, NE8000 e S5732/S6720/S6730; seleção curada, sem promessa de cobrir todas as famílias. |
| Intelbras | OLT | 8820 I, 4840 E e 8820 G anterior; conferir disponibilidade comercial regional. |
| Juniper | Roteador | Apenas linha MX, conforme pedido; MX301 adicionado, modelos EOL mantidos em anteriores. |
| MikroTik | Roteador, Firewall, Switch | CCR/RB/hEX e CRS; nenhum CRS3xx foi classificado como descontinuado sem aviso oficial. |
| Parks | OLT | 30028, 40016, 50028 e 50048; 30024 em anteriores. |
| VSOL | OLT | Catálogos China/global e Brasil comparados separadamente abaixo. |
| ZTE | OLT, Switch | C350M/C6xx, inclusive 50G PON e externas; switches históricos Multilaser PRO em anteriores. |

Esta revisão verifica tipos, exemplos e lacunas confirmadas nas fontes públicas. Não certifica todos os SKUs históricos, homologações, suporte nem disponibilidade em todos os países.

**Tipo** descreve a classe do equipamento; **Função** descreve o uso na rede. Por exemplo, A10 + Firewall + CGNAT, Hillstone + Firewall + CGNAT ou Cisco ASR + Roteador + CGNAT. A função não muda o catálogo nem o método de backup. Alguns modelos práticos aparecem sob mais de um tipo, como A10 e MikroTik CCR em Firewall e Roteador. As famílias MikroTik RB450/RB450G/RB450Gx4, hEX/750, RB3011/RB4011 e os switches CRS3xx também constam no catálogo. RB450 e RB450G aparecem em **Linhas anteriores**, pois as páginas de produto da MikroTik os marcam como descontinuados; RB450Gx4 aparece em **Modelos atuais**.

Em **MikroTik + Switch**, a série CRS3xx inclui os modelos internos CRS304, CRS305, CRS309, CRS310, CRS312, CRS317, CRS320, CRS326, CRS328 e CRS354, além dos códigos de produto externos CRS305 (FiberBox Plus), CRS310 (netFiber 9) e CRS318 (netPower 15FR/16P). A comparação foi feita com o [catálogo atual de switches](https://mikrotik.com/products/group/switches) e as [páginas de produto](https://manual.mikrotik.com/hardware/switches/) da MikroTik. O CRS125 é de uma série anterior, não da CRS3xx. Não há afirmação de que todos os modelos CRS3xx já vendidos foram identificados nem de que algum CRS3xx específico esteja descontinuado sem confirmação do fabricante.

Na revisão de 05/12/2026, não foi encontrado aviso oficial de fim de venda para um CRS3xx específico. Por isso, nenhum CRS3xx foi transferido para **Linhas anteriores** com base apenas em idade ou em ausência de resultado de busca. A lista de modelos anteriores continua aberta a adições com identificação precisa do SKU e fonte de ciclo de vida.

Para **VSOL + OLT**, o catálogo inclui os modelos GPON, EPON, XG/XGS-PON, Combo PON, chassis e a variante externa listados no [catálogo atual de OLTs](https://www.vsolcn.com/products/olt), incluindo as linhas V3600 e V5600. A V-Sol Brasil lista a GPON V1600G1 como descontinuada; as EPON V1600D4-L, V1600D16 e V3600D8 aparecem em documentação ou downloads anteriores e foram agrupadas em **Linhas anteriores**, sem afirmar que seu suporte terminou. Os módulos ópticos OLT SFP não aparecem como equipamentos. Para **FiberHome + OLT**, há modelos AN6000 em **Modelos atuais** e a família AN5000 em **Linhas anteriores**. O aviso de ciclo de vida da FiberHome deve ser consultado para cada placa e variante AN5000.

O [catálogo VSOL Brasil de OLTs](https://www.vsolbr.com.br/categoria-produto/olt/) mostra sete modelos: V1600D4-DP, V1600GS-F, V1600GS-R, V1600G2-B, V1600GT, V1600G0-B e V1600G1-B. Todos estão em **Modelos atuais** no seletor. A [categoria brasileira de descontinuados](https://www.vsolbr.com.br/categoria-produto/descontinuados/) inclui a OLT V1600G1, em **Linhas anteriores**. Os demais modelos atuais VSOL foram encontrados no catálogo da China/global; a presença ali não confirma venda ou homologação no Brasil. V1600D4-L, V1600D16 e V3600D8 permanecem em **Linhas anteriores** por documentação histórica, sem confirmação de descontinuação global.

Na revisão geral, os avisos oficiais de fim de venda levaram as famílias Thunder 4440/5440/5840/6440/7440 e 14045 da A10, os ASR 1000 selecionados da Cisco e os E/E-Pro da Hillstone para **Linhas anteriores**. Fim de venda não significa fim de suporte: a data de suporte é própria de cada aviso. Também foram incluídas variantes OLT [C-DATA](https://www.cdatatec.com/products/cdata-olt/), [ZTE](https://www.zte.com.cn/global/product_index/optical_access_en/pon-olt/zxa10/zxa10-c600h.html) e [Parks 50048](https://www.parks.com.br/download-datasheets-produtos-parks), além do Juniper MX301 presente na [lista de downloads MX](https://support.juniper.net/support/downloads/?f=mx).

Para a linha **Multilaser PRO by ZTE**, cadastre o fabricante **ZTE**. O catálogo Multilaser PRO de 2020 relaciona as OLTs ZXA10 C320 (código comercial RE884), C350 (RE896) e C300 (RE887), além dos switches ZXR10 5960-32DL (RE950) e 5960-64DL (RE951). As OLTs aparecem ao selecionar **Tipo: OLT**; os ZXR10, em **Tipo: Switch**. Esses itens estão em **Linhas anteriores** por virem de catálogo histórico, sem declaração de fim de suporte ou de venda para cada modelo. A escolha do modelo não altera o mecanismo de backup.

Para **Datacom**, o tipo **OLT** oferece as linhas DM4610, DM4611, DM4612, DM4615, DM4616 (XGS-PON) e DM4618, incluindo variantes de portas. O tipo **Switch** oferece as famílias de acesso, agregação e LAN listadas no catálogo público da Datacom, incluindo DM4350, DM4372, DM4770 e DM4780. O nome do modelo serve para identificação; funções de switching de uma OLT não a transformam em equipamento do tipo Switch no cadastro.

Os switches EDD **DM2104** (G1, G2 e variantes E1) e DM2106 foram incluídos em **Linhas anteriores**. A [documentação da família DM2100-EDD](https://datacom.com.br/pt/produtos/switches/dm2100-edd) confirma a classe Switch, e os [datasheets históricos](https://datacom.com.br/uploads/product/file/9824aeacd134d1c69a6bfeef1dd7b5b7.pdf) identificam as variantes. A família DM3000 também foi movida para **Linhas anteriores**, pois a [Datacom a descreve como descontinuada](https://datacom.com.br/es/busca?page=2). Não há confirmação pública de fim de suporte para cada variante DM2104.

Em **Cisco + Switch**, o Nexus 3064PQ aparece em **Linhas anteriores**, conforme o [aviso de fim de venda da Cisco](https://www.cisco.com/c/en/us/products/collateral/switches/nexus-3000-series-switches/eol_c51-713679.html). Em **Cisco + Roteador**, o painel sugere ASR e exclui os Catalyst C9xxx e Nexus. O JavaScript usa o Tipo e o Fabricante do mesmo formulário para filtrar as opções.

Em **Huawei + OLT**, a série MA5800 inclui X2, X7, X15 e X17; as OLTs MA5608T, MA5680T e MA5683T aparecem em **Linhas anteriores**. Em **Huawei + Switch**, constam variantes das linhas S5732, S6720 e S6730. A família OLT FiberHome AN5xxx inclui AN5116 e AN5516; AN6000 permanece na lista de modelos atuais. ONUs/ONTs não entram na lista de OLTs.

Para **Juniper**, o catálogo oferece sugestões apenas em **Roteador** (família MX). MX5, MX10, MX40, MX80, MX104, MX150, MX10003 e MX10016 aparecem em **Linhas anteriores**, conforme a [lista de downloads da Juniper](https://support.juniper.net/support/downloads/?f=mx), que os identifica como EOL. Outros tipos e modelos continuam aceitos por digitação livre, sem sugestões automáticas.

**Modelos atuais** significa que a linha foi encontrada em documentação ou catálogo público consultado em 05/12/2026. **Linhas anteriores** reúne famílias mais antigas e modelos com fim de venda conhecido. Essas etiquetas não comprovam disponibilidade comercial, suporte ou fim de vida de cada SKU e país; confirme esses pontos com o fabricante antes de comprar ou substituir equipamento.

## Referências do catálogo inicial

| Fabricante | Referência pública do fabricante |
| --- | --- |
| A10 Networks | [Thunder Series](https://documentation.a10networks.com/docs/Install/Hardware/thunder-series-installations/), [Thunder CGN](https://www.a10networks.com/wp-content/uploads/A10-DS-Thunder-CGN-Physical-Appliance-Specifications.pdf), [fim de venda](https://www.a10networks.com/support/end-of-sales/) |
| C-DATA | [Linha OLT e variantes](https://www.cdatatec.com/products/cdata-olt/) |
| Cisco | [Catalyst 9000](https://www.cisco.com/site/us/en/products/networking/switches/catalyst-9000-switches/index.html), [ASR 1000 e CGN](https://www.cisco.com/c/en/us/products/collateral/routers/asr-1000-series-aggregation-services-routers/guide-c07-731639.html), [avisos ASR 1000](https://www.cisco.com/c/en/us/products/routers/asr-1000-series-aggregation-services-routers/eos-eol-notice-listing.html), [Nexus 3064PQ](https://www.cisco.com/c/en/us/products/collateral/switches/nexus-3000-series-switches/eol_c51-713679.html) |
| Datacom | [catálogo de produtos (OLTs e switches)](https://datacom.com.br/pt/produtos/todos), [DM4610](https://datacom.com.br/pt/produtos/gpon/dm4610-4gpon), [DM4370](https://datacom.com.br/pt/produtos/switches/dm4370) |
| FiberHome | [AN6000](https://en.fiberhome.com/AN6000Series.html), [ciclo de vida AN5000/AN5516](https://en.fiberhome.com/productnotice/20250721/47386.html), [OLTs AN5516](https://www.smartolt.com/fiberhome-an5000-olt-initial-setup.html) |
| Hillstone | [E-Series](https://www.hillstonenet.com/wp-content/uploads/Hillstone_NGFW_E-Series_5.5R2_EN.pdf), [E-Pro](https://www.hillstonenet.com/products-edge-protection-e-pro-ngfw/), [fim de venda E/E-Pro](https://www.hillstonenet.com/more/services/end-of-life-policy-and-announcement/) |
| Huawei | [MA5800](https://carrier.huawei.com/en/products/fixed-network/access/OLT/smart-ng-olt-ma5800), [MA5680T/MA5683T](https://carrier.huawei.com/~/media/CNBG/Downloads/Product/Fixed%20Network/access/chinese/D-CCAP%E8%A7%A3%E5%86%B3%E6%96%B9%E6%A1%88%E5%BD%A9%E9%A1%B5.pdf), [S5732](https://e.huawei.com/en/products/switches/campus-switches/s5732-h), [S6720](https://e.huawei.com/en/material/MaterialDownload?language=en&materialid=8e64c6157a9648ad9b0eaafda1190a1d), [S6730](https://e.huawei.com/cn/products/switches/campus-switches/s6730-h) |
| Intelbras | [OLT 8820 I](https://www.intelbras.com/pt-br/ajuda-download/download/olt-8-portas-gpon-olt-8820-i), [OLT 4840 E](https://www.intelbras.com/en/olt-4-port-epon-and-8-port-gigabit-ethernet-olt-4840-e) |
| Juniper | [roteadores MX e indicação EOL](https://support.juniper.net/support/downloads/?f=mx) |
| MikroTik | [Roteadores Ethernet](https://manual.mikrotik.com/hardware/ethernet-routers/), [Switches CRS](https://manual.mikrotik.com/hardware/switches/), [catálogo de switches](https://mikrotik.com/products/group/switches), [RB450](https://mikrotik.com/product/RB450), [RB450G](https://mikrotik.com/product/RB450G), [RB450Gx4](https://mikrotik.com/product/rb450gx4), [hEX/750](https://mikrotik.com/product/RB750Gr3), [RB3011](https://mikrotik.com/product/RB3011UiAS-RM), [RB4011](https://mikrotik.com/product/rb4011igs_rm) |
| Parks | [Guia de OLTs](https://www.parks.com.br/es/guia-instalacao-olt-gpon-fiberlink-parks), [datasheets e 50048](https://www.parks.com.br/download-datasheets-produtos-parks) |
| VSOL | [Catálogo global de OLTs](https://www.vsolcn.com/products/olt), [catálogo Brasil](https://www.vsolbr.com.br/categoria-produto/olt/), [descontinuados no Brasil](https://www.vsolbr.com.br/categoria-produto/descontinuados/), [V5600X2/X7](https://www.vsolcn.com/products/chassis-olt), [datasheet V1600D4-L](https://www.vsolcn.com/wp-content/uploads/2023/03/V1600D4-L-Datasheet-V1.3-EN.pdf), [datasheet V1600D16](https://es.vsolcn.com/wp-content/uploads/2023/03/V1600D16-Datasheet-V1.3-EN-1.pdf), [firmware V3600D8](https://www.vsolcn.com/down/v3600d8-epon-olt-firmware) |
| ZTE | [ZXA10 C650](https://www.zte.com.cn/global/home_and_enterprise/campus_network/zxa10_c650.html), [ZXA10 C600](https://www.zte.com.cn/global/home_and_enterprise/campus_network/zxa10_c600.html), [catálogo Multilaser PRO by ZTE (2020)](https://mkt.multilaser.com.br/emkt/mkt/2020/INSTITUCIONAL/catalogos/catalogo_multilaser_pro.pdf), [ZXR10 5960](https://www.zte.com.cn/global/product_index/ip_network_en/item03_en/zxr10-5960/zxr10_5960.html) |

O catálogo é uma lista inicial de sugestões, não um inventário exaustivo de todos os SKUs. Para ampliar ou corrigir uma linha, edite `app/config/device_models.php`, revise a fonte e publique uma nova versão. Modelos personalizados continuam aceitos no formulário.
