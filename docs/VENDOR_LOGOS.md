# Identificação visual dos fabricantes

A lista canônica de fabricantes está em `app/app/Models/Device.php`. O componente `app/resources/views/components/vendor-badge.blade.php` mostra um arquivo local quando existe uma versão adequada para o marcador pequeno. O nome completo continua visível na tabela e no título. Outros fabricantes usam uma sigla, inclusive valores legados que não estejam na lista.

| Fabricante | Arquivo | Origem |
| --- | --- | --- |
| A10 Networks | `a10.png` | [favicon do site oficial da A10](https://www.a10networks.com/wp-content/uploads/favicon-48x48.ico), convertido para PNG sem alterar os pixels |
| C-DATA | `c-data.ico` | [site da C-DATA](https://www.cdatatec.com/favicon.ico) |
| Cisco | `cisco.svg` | [Simple Icons](https://github.com/simple-icons/simple-icons/blob/develop/icons/cisco.svg) |
| FiberHome | `fiberhome.ico` | [site da FiberHome](https://en.fiberhome.com/r/cms/fhgj/fenghuoguoji/images/favicon.png) |
| Hillstone | `hillstone.png` | [site da Hillstone](https://www.hillstonenet.com/wp-content/uploads/cropped-hillstone-networks-favicon-1-192x192.png) |
| Huawei | `huawei.svg` | ícone já existente no projeto |
| Intelbras | `intelbras.png` | [favicon do site oficial da Intelbras](https://www.intelbras.com/favicon.ico), convertido para PNG sem alterar os pixels |
| Juniper | `juniper.svg` | [Simple Icons](https://github.com/simple-icons/simple-icons/blob/develop/icons/junipernetworks.svg) |
| MikroTik | `mikrotik.svg` | ícone já existente no projeto |
| Parks | `parks.png` | [site da Parks](https://static.wixstatic.com/media/77cdd2_8aa361ed227846daa13a3ed93ef76546%7Emv2.png/v1/fill/w_192%2Ch_192%2Clg_1%2Cusm_0.66_1.00_0.01/77cdd2_8aa361ed227846daa13a3ed93ef76546%7Emv2.png) |
| VSOL | `vsol.png` | [site da VSOL](https://www.vsolcn.com/wp-content/uploads/2025/11/cropped-vsol-website-logo.png) |
| ZTE | `zte.svg` | [Wikimedia Commons](https://commons.wikimedia.org/wiki/File:ZTE-logo.svg) |

Datacom usa a sigla DC: o favicon encontrado contém o nome completo e fica ilegível no espaço de 22 × 22 pixels do marcador. Marcas e nomes permanecem propriedade de seus titulares; a exibição identifica o fabricante do equipamento.
