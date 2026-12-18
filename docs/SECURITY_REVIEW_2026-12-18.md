# Revisão de segurança — 18/12/2026

## Escopo e decisão

Revisão da v2.6.121 em laboratório: dependências PHP e Python, imagens Docker, Docker Engine, Nginx do host, autenticação web e fluxo de atualização. MFA ficou para uma etapa posterior. Nenhuma instalação de cliente foi alterada.

## Achados confirmados

- `composer audit --locked` encontrou 35 avisos no lockfile anterior (8 altos, 22 médios, 5 baixos); 6 referem-se diretamente ao Laravel 13.45.0. O Symfony HTTP Foundation 8.2.0 estava na faixa afetada por CVE-2026-149603. Os avisos precisam de análise de uso; a presença da versão afetada não comprova exploração.
- O PHP dos contêineres estava em 8.4.27, atrás da atualização de segurança 8.4.29. O Nginx interno estava em 1.30.6. O Docker Engine do laboratório estava em 29.8.2; o APT oferece 29.10.2. O Nginx do host estava em 1.26.3-3+deb13u10; o APT oferece deb13u12.
- O Paramiko 4.0.0 aparece no aviso de baixa severidade CVE-2026-44405. A atualização para 5.0.0 foi testada no laboratório: os backups Huawei e VSOL passaram, mas o MikroTik falhou porque o equipamento usa `ssh-rsa`, removido pelo Paramiko 5. O Paramiko 4 foi mantido para preservar o backup e o aviso continua pendente até a troca do algoritmo SSH nesses equipamentos.
- O limite anterior de login era de 5 tentativas por minuto por identificador e IP combinados. Tentativas distribuídas contra uma conta podiam contornar esse limite. Limites de aplicação reduzem esse risco, mas não substituem proteção de borda contra ataques de negação de serviço.
- O scanner de imagens encontrou avisos em pacotes do sistema e bibliotecas de terceiros. A contagem bruta inclui componentes sem uso ou sem correção disponível; não foi interpretada como número de falhas exploráveis do produto.

## Correções preparadas

- Lockfile PHP atualizado com Laravel 13.48.0, Symfony HTTP Foundation 8.2.2, Guzzle 8.8.1 e respectivas dependências compatíveis. O `composer audit --locked` da versão candidata não retornou avisos.
- Imagens PHP fixadas em 8.4.29. O Nginx interno usa 1.30.9 e aplica as correções Alpine disponíveis durante o build.
- Login limitado também por identificador normalizado, independentemente do IP: 20 tentativas em 5 minutos, além do limite existente de 5 por minuto por identificador e IP. O bloqueio é temporário e auditado. Uma conta sob ataque pode sofrer bloqueio temporário; isso deve ser monitorado.
- O instalador busca imagens de serviço atualizadas. O atualizador as busca e reconstrói imagens base com `--pull` apenas quando a release altera a infraestrutura ou falta uma imagem local; releases apenas de código continuam reutilizando imagens.

## Controles existentes e limites

O painel usa HTTPS no proxy externo, cookies `Secure`/`HttpOnly`/`SameSite=Lax`, CSRF, sessões regeneradas no login, RBAC, auditoria e `APP_DEBUG=false` nas instalações feitas pelo instalador. PostgreSQL e Redis não publicam portas; o Nginx interno escuta somente em loopback do host. O FTP publicado depende da ACL de rede configurada no host. A API de integração permanece desativada por padrão.

O novo limite por conta reduz tentativas de senha distribuídas, mas uma botnet com identificadores variados ainda pode gerar carga. Para expor o painel à internet pública, usar também controle de acesso de rede ou proteção de borda adequada. MFA será avaliado em outra etapa. A revisão não encontrou execução de shell com entrada do usuário nos fluxos examinados; isso não substitui auditoria dinâmica ou teste de penetração.

## Evidências e limites

A suíte PHP da candidata, na imagem PHP 8.4.29, passou com 692 testes e 5.101 verificações. A suíte Python passou com 157 testes; após o ensaio de Paramiko 5, o teste específico do transporte MikroTik foi repetido e passou com Paramiko 4. Os 10 testes do canal de atualização passaram. `bash -n`, `docker compose config`, `composer validate` e `composer audit --locked --no-dev` passaram, este último sem avisos.

O laboratório recebeu Docker Engine 29.10.2, Nginx do host 1.26.3-3+deb13u12, PHP 8.4.29, Nginx interno 1.30.9, PostgreSQL 17.12 e Redis 8.12.2. O backup prévio do banco teve manifesto, SHA-256, tamanho e formato conferidos. `system:recovery-check` e `engine:health` ficaram saudáveis após a troca de contêineres; o login HTTPS respondeu 200. Os backups SSH de teste Huawei, VSOL e MikroTik terminaram com sucesso na configuração final.

O Trivy foi executado nas imagens finais com a mesma base de avisos usada na linha inicial. As contagens incluem pacotes presentes nas imagens, mesmo que não sejam alcançados pela aplicação:

| Imagem | Antes (total/críticos/altos) | Depois (total/críticos/altos) |
| --- | ---: | ---: |
| Aplicação e motor PHP | 4.289 / 5 / 495 | 1.833 / 3 / 146 |
| FTP | 4.234 / 4 / 479 | 1.688 / 2 / 125 |
| MEGA | 528 / 0 / 87 | 507 / 0 / 82 |
| PostgreSQL | 807 / 2 / 244 | 471 / 2 / 101 |
| Redis | 306 / 0 / 65 | 198 / 0 / 50 |
| Nginx interno | 142 / 5 / 36 | 0 / 0 / 0 |

Os três avisos críticos restantes na imagem PHP não tinham versão corrigida indicada pelo scanner e envolvem cabeçalhos do kernel usados na construção, cliente OpenSSH e libxml2. O PostgreSQL mantém dois avisos críticos, incluindo um no binário `gosu` incorporado à imagem base; o scanner ainda indica correções para 31 avisos altos nessa imagem. Trocar esse binário ou a base exige validação própria antes de afetar o banco. Nenhuma dessas contagens demonstra exploração. O resultado do scan depende da base de avisos consultada e deve ser reavaliado periodicamente.

A revisão não incluiu teste de penetração externo nem tráfego malicioso real. A compatibilidade SSH foi verificada nos três fabricantes disponíveis para teste ativo, sem cobrir todos os modelos e versões dos clientes. O Docker Engine do host é gerenciado pelo sistema operacional de cada instalação e não muda somente ao instalar uma release do Backup Manager. O aviso de baixa severidade do Paramiko permanece até a migração dos MikroTik legados; não remover o suporte `ssh-rsa` sem testar os equipamentos afetados.

## Ensaio adicional: RouterOS 6 e 7 com Paramiko 5.1

Após a v2.6.122, dois MikroTik do laboratório foram testados sem mudar suas configurações. Com o motor publicado em Paramiko 4, o RouterOS 6.45.7 concluiu a execução #2470 e o RouterOS 7.23.8 concluiu a #2471, ambos na primeira tentativa. Em contêiner isolado, com o pacote Paramiko 5.1.0 conferido pelo SHA-256 publicado no PyPI, a negociação SSH do RouterOS 6.45.7 falhou antes da autenticação com `IncompatiblePeer: no acceptable host key`. A do RouterOS 7.23.8 negociou `rsa-sha2-256`. Removendo apenas a inclusão forçada de `ssh-rsa` em uma cópia temporária do driver, o backup real do RouterOS 7.23.8 concluiu como execução #2472 na primeira tentativa, em 3,84 segundos. O motor normal foi restabelecido em Paramiko 4 e `system:recovery-check` retornou `HEALTHY`.

Assim, Paramiko 5.1 funciona com o RouterOS 7 testado, mas a troca global quebraria o RouterOS 6.45.7. Não foi feita alteração no equipamento nem no driver publicado. A próxima etapa é validar uma atualização ou configuração SSH compatível nesse RouterOS 6 e repetir o backup com verificação da chave do host antes de propor a troca global; isso pode afetar outros clientes SSH do equipamento. O teste cobre somente esses dois dispositivos, não todas as versões RouterOS.

## Referências

- [Avisos do Laravel](https://github.com/laravel/framework/security/advisories)
- [CVE-2026-149603 do Symfony](https://symfony.com/cve-2026-149603)
- [PHP 8.4.29](https://www.php.net/releases/8_4_29.php)
- [Notas do Docker Engine 29](https://docs.docker.com/engine/release-notes/29/)
- [Avisos do Nginx](https://nginx.org/en/security_advisories.html)
- [CVE-2026-44405 no rastreador Debian](https://security-tracker.debian.org/tracker/CVE-2026-44405)
- [Mudanças incompatíveis do Paramiko 5](https://www.paramiko.org/changelog.html#5.0.0)
- [Pacote e SHA-256 do Paramiko 5.1.0](https://pypi.org/project/paramiko/5.1.0/)
- [Configuração SSH e chaves de host do RouterOS](https://manual.mikrotik.com/docs/management-tools/ssh/)
