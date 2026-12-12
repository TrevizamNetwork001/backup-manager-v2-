# Integração de leitura com Hermes Agent

O Hermes Agent consulta o Backup Manager por HTTPS quando recebe uma pergunta sobre equipamentos, backups ou falhas. O fluxo usa a [API v2](API_REFERENCE_V2.md). Cada cliente configura a integração na **própria instância** do Backup Manager e no **próprio ambiente** do Hermes. O Backup Manager não precisa acessar o servidor do Hermes; o domínio público do Hermes não participa da autenticação da API.

Não há um cadastro de "Hermes" como equipamento ou usuário do painel. Para cadastrar a integração, o administrador autoriza o IPv4 de saída do Hermes e cria um token de API com nome identificável. O cliente pode usar uma VPS, um servidor local ou outro ambiente capaz de acessar a instância por HTTPS.

## Preparação no Backup Manager

1. Confirme o IPv4 **de saída** do ambiente onde o Hermes executa o cliente HTTP. Ele pode ser diferente do IP usado para entrar por SSH ou do endereço do domínio do Hermes. Autorize apenas esse IPv4 com máscara `/32` em **Configurações → API de integração** da instância do cliente, preservando as origens existentes.
2. Crie um token **API v2 · leitura operacional completa** (`read_extended`). Dê um nome como `Hermes - Cliente Exemplo` e escolha um prazo de validade ou **Sem expiração**. O valor completo aparece uma única vez.
3. Deixe a API ativada. Ela exige HTTPS, IP autorizado e `Authorization: Bearer` em cada chamada.

Tokens `read_admin` e `read_artifacts` são separados. A consulta operacional inicial não precisa deles. O token de arquivos permite baixar backups que podem conter senhas; use-o apenas se esse acesso for necessário. Nenhum escopo da API permite alterar dados.

### Exemplo fictício de cadastro

| Item | Valor de exemplo |
| --- | --- |
| URL da instância do cliente | `https://backup.cliente.example:8443` |
| IPv4 de saída do Hermes | `192.0.2.10` |
| Origem autorizada no painel | `192.0.2.10/32` |
| Nome do token | `Hermes - Cliente Exemplo` |
| Escopo do token | `read_extended` |

`192.0.2.10` e `cliente.example` são valores reservados para documentação. Substitua-os pelos dados do cliente; nunca copie a lista de IPs ou o token de outra instalação.

## Preparação no Hermes

A skill local `backup-manager` pode ficar em `~/.hermes/skills/backup-manager/`, com um cliente HTTP em `scripts/bm.py`. Ela deve usar somente rotas permitidas da API v2, método `GET`, filtros validados, paginação limitada e TLS verificado. Não deve aceitar URL arbitrária nem seguir redirecionamentos. Para detalhes do formato de skills e das variáveis protegidas, consulte a [documentação oficial do Hermes](https://hermes-agent.nousresearch.com/docs/developer-guide/creating-skills).

Guarde o token operacional como `BM_READ_TOKEN` no mecanismo de segredos do Hermes ou em `~/.hermes/.env` no servidor do agente, pertencente ao usuário que executa o Hermes e com permissão `0600`. Nunca coloque tokens em prompts, repositórios, URLs, logs ou exemplos de documentação. Se futuramente usar rotas administrativas ou arquivos, guarde `BM_ADMIN_TOKEN` e `BM_FILE_TOKEN` separadamente e configure a skill para não trocar um escopo pelo outro.

Configure a skill com a URL HTTPS **da instância do próprio cliente**, como no exemplo da tabela. Para certificados de CA privada, instale a CA confiável no ambiente do Hermes; não desative a verificação TLS.

## Teste de ponta a ponta

1. A partir do servidor do Hermes, confirme que o IP público de saída é o autorizado e que DNS, porta HTTPS e certificado funcionam. Um `302` na raiz do site confirma a conexão web, mas não comprova acesso à API.
2. Com `BM_READ_TOKEN` configurado, consulte `GET /api/v2/capabilities`. O esperado é HTTP `200` e `data.version = "v2"`.
3. Consulte `GET /api/v2/devices?per_page=1`. O esperado é HTTP `200`, um item em `data` quando há equipamentos e a contagem total em `meta.total`.
4. Pergunte em linguagem natural por equipamentos com problema e por falhas ocorridas hoje. A skill deve distinguir a **saúde atual** de um equipamento do **histórico de execuções**: uma falha antiga pode ter sido seguida por um backup bem-sucedido.
5. Confira IDs, estados e horários com o painel. Os horários da API usam ISO 8601 com fuso; a resposta ao usuário pode convertê-los para o fuso da instância.

Registre o resultado de cada cliente separadamente. `capabilities` e `devices?per_page=1` com HTTP `200` validam autenticação e consulta operacional básica; uma pergunta sobre saúde atual e outra sobre falhas do dia validam a interpretação do Hermes. Esses testes não provam que todas as rotas foram exercitadas. Os tokens administrativos e de arquivos não são necessários para o teste inicial.

## Erros comuns

| HTTP | Verificar |
| --- | --- |
| `401` | Token ausente, expirado, revogado ou não carregado no processo do Hermes. |
| `403` | IP de saída diferente do autorizado, acesso sem HTTPS ou escopo insuficiente. |
| `404` | API desativada, rota incorreta ou recurso inexistente. |
| `429` | Limite de chamadas; reduza a frequência e use paginação. |

Ao trocar o servidor do Hermes ou seu IP de saída, atualize a lista de origens **da instância daquele cliente**. Ao trocar o token, configure o novo valor no Hermes do mesmo cliente, valide uma consulta e revogue o antigo no painel. A [referência da API v2](API_REFERENCE_V2.md) lista todas as rotas, filtros e campos disponíveis.
