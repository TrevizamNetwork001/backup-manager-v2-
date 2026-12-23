# Auditoria de diferenças de configuração — 23/12/2026

Foi analisado o histórico disponível no laboratório: 403 artefatos de configuração de 14 equipamentos. Os arquivos foram agrupados por equipamento e política; uploads temporários e `.dat` binários ficaram fora da sequência textual. Após a correção da leitura de arquivos com extensão incorreta, 306 pares consecutivos de texto foram comparados. A análise não publicou linhas de configuração nem segredos.

| Fabricante | Pares | Iguais | Só metadados de horário | Diferentes | Sem texto comparável |
| --- | ---: | ---: | ---: | ---: | ---: |
| Huawei | 144 | 55 | 0 | 89 | 0 |
| MikroTik | 124 | 0 | 122 | 2 | 0 |
| VSOL | 30 | 29 | 0 | 1 | 0 |
| FiberHome | 8 | 4 | 1 | 3 | 0 |

No MikroTik, os 122 pares da coluna de metadados diferiam somente no horário do primeiro cabeçalho do export; a v2.6.130 já ignora esse horário no cálculo do diff. Dois pares mantêm diferenças de configuração ou versão. Na FiberHome, o par #1051/#1052 diferia em `!complieTime` e na quebra de linha final; foi corrigido na v2.6.131. Outro marcador gerado pela FiberHome, `!@@@@save time`, também é normalizado. O par #1141/#1160 continua diferente depois dessa normalização, pois outras linhas mudaram.

Nos pares Huawei analisados, nenhuma diferença era composta exclusivamente por comentários datados. Há alterações além dos horários nos pares pequenos de roteadores e nos pares maiores de OLTs; não foi aplicada uma regra genérica de exclusão. A reavaliação dos nove pares inicialmente indisponíveis mostrou que cinco pares de texto eram idênticos, dois tinham diferenças textuais extensas e dois incluíam o arquivo temporário #958, de 7 MB, com assinatura binária `DBv2`. Os arquivos chamados `.zip` nesses sete pares eram texto puro, não arquivos ZIP. O leitor passou a reconhecer esse conteúdo e o histórico textual passou a ignorar o upload temporário. Os backups originais permanecem intactos; o binário #958 não pode ser comparado como configuração. Arquivos `.dat` binários também são tratados separadamente.

Os resultados refletem os arquivos disponíveis no laboratório nessa data. Novos formatos ou versões de firmware devem ser avaliados com amostras próprias antes de ignorar outras linhas.
