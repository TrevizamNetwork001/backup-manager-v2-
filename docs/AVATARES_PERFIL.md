# Avatares do perfil

Estado em 27/10/2026. O usuário autenticado abre **Meu perfil** pelo avatar no rodapé da barra lateral. A página permite enviar uma foto, escolher um avatar pronto ou remover o avatar para voltar à inicial do nome.

## Opções prontas

| Nome na interface | Identificador | Arquivo |
| --- | --- | --- |
| Golfinho | `azul` | `app/public/assets/avatars/azul.png` |
| Tartaruga | `verde` | `app/public/assets/avatars/verde.png` |
| Astronauta | `violeta` | `app/public/assets/avatars/violeta.png` |
| Raposa | `laranja` | `app/public/assets/avatars/laranja.png` |
| Flor | `rosa` | `app/public/assets/avatars/rosa.png` |
| Robô | `grafite` | `app/public/assets/avatars/grafite.png` |
| Homem | `homem-careca` | `app/public/assets/avatars/homem-careca.png` |
| Boi | `boi` | `app/public/assets/avatars/boi.png` |
| Kuririn | `kuririn` | `app/public/assets/avatars/kuririn.png` |
| Leão | `leao` | `app/public/assets/avatars/leao.png` |
| Coruja | `coruja` | `app/public/assets/avatars/coruja.png` |
| CEO | `ceo` | `app/public/assets/avatars/ceo.png` |

Os identificadores e rótulos ficam em `User::AVATAR_PRESETS` e `User::AVATAR_PRESET_LABELS`. A view monta a grade a partir dessas listas; a rota `profile.avatar.preset` aceita somente os identificadores definidos em `AVATAR_PRESETS`. Cada arquivo deve existir com o mesmo identificador e extensão `.png`, pois as views leem sua data de modificação para atualizar o cache do navegador.

## Mudanças de 27/10/2026

- **Raposa** já fazia parte da galeria; foi mantida e incluída na verificação de seleção.
- **Coruja** e **CEO** foram adicionados como opções prontas. As imagens foram geradas pela ferramenta integrada de geração de imagens para combinar com os retratos 3D da galeria: coruja marrom com olhos expressivos e executivo de blazer, ambos em fundo azul. São personagens genéricos, sem texto ou logotipo.
- **Android** foi adicionado inicialmente, depois substituído por **Leão** a pedido do usuário. O arquivo `android.png` foi removido e `android` deixou de ser aceito na seleção. O leão é um retrato 3D com juba, expressão amigável e fundo azul, criado pela mesma ferramenta.
- **Burro** foi considerado, mas retirado do escopo a pedido do usuário. Não há opção nem arquivo correspondente.

As três imagens finais geradas nesta rodada são PNG quadrados de 1254 × 1254 px. Seu enquadramento privilegia rosto e ombros para manter a leitura na miniatura circular. Os prompts usados pediram retratos 3D amigáveis, fundo azul, composição centralizada e ausência de texto, acessórios, logotipos e marca d'água. As imagens foram salvas em `app/public/assets/avatars/`.

## Comportamento do perfil

- Escolher um avatar pronto grava seu identificador em `users.avatar_preset`, limpa `users.avatar_path` e apaga a foto anterior do armazenamento privado, caso exista.
- Enviar foto aceita JPG, PNG ou WebP de até 2 MB e 2048 × 2048 px. A foto fica no disco local em `avatars/{id}/`, é servida apenas ao próprio usuário pela rota autenticada `profile.avatar.show` e substitui o avatar pronto.
- Remover o avatar limpa os dois campos e volta a mostrar a inicial do nome. As alterações e a remoção são registradas na auditoria.
- O avatar aparece no rodapé da barra lateral e na página **Meu perfil**. A grade de opções é exibida somente nessa página.

## Compatibilidade do Android

A migração `2026_10_27_201411_replace_android_avatar_preset_with_lion.php` converte `users.avatar_preset = 'android'` para `leao` quando as migrações forem aplicadas. Seu `down()` não desfaz a conversão: depois da atualização, usuários podem escolher Leão por conta própria, e uma reversão em massa alteraria essas escolhas.

Na instância consultada em 31/10/2026, havia **0 usuários** usando Android. Após backup validado do banco e simulação do SQL, a migração foi aplicada em produção. Ela permanece no fluxo normal de atualização para outras instalações que ainda tenham `android` gravado, pois as views acessam o arquivo do avatar selecionado.

## Arquivos e verificação

| Arquivo | Responsabilidade |
| --- | --- |
| `app/app/Models/User.php` | Lista e rótulos dos avatares permitidos. |
| `app/public/assets/avatars/*.png` | Imagens públicas dos avatares prontos. |
| `app/resources/views/profile/edit.blade.php` | Seleção e prévia no perfil. |
| `app/resources/views/layouts/app.blade.php` | Avatar na barra lateral. |
| `app/app/Http/Controllers/ProfileAvatarController.php` | Validação, armazenamento, seleção e remoção. |
| `app/database/migrations/2026_10_27_201411_replace_android_avatar_preset_with_lion.php` | Conversão de escolhas antigas de Android. |
| `app/tests/Feature/ProfileAvatarTest.php` | Upload, seleção, rejeição de Android, conversão e acesso. |

Verificação final da alteração: `ProfileAvatarTest.php` passou com **5 testes e 89 asserções**; Pint passou nos arquivos PHP alterados; a nova migração passou em `php -l` e na comparação com Pint; `git diff --check` não apontou erros.
