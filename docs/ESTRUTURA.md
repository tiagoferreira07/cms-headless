# Estrutura do projeto: que ficheiro faz o quê

Mapa das pastas e ficheiros a 18 de dezembro de 2026, com tudo o que entrou até ao PR 23. As funcionalidades estão em [`FUNCIONALIDADES.md`](FUNCIONALIDADES.md); como passar a maqueta de um cliente para o site está em [`GUIA-AGENTES.md`](GUIA-AGENTES.md).

## A ideia em três peças

O projeto é **uma só aplicação Laravel** com três partes que partilham a mesma base de dados:

| Peça | Endereço | Feita com | Pasta principal |
| --- | --- | --- | --- |
| Site público do cliente | `/`, `/servicos`, `/contactos`… | Blade, Tailwind e um pouco de JavaScript sem bibliotecas, desenhado no servidor | `resources/views/site`, `resources/views/blocks`, `resources/css/app.css`, `resources/js/app.js` |
| Painel de administração | `/admin` | Vue 3 e Tailwind, fala com o servidor por `/api/admin` | `resources/js/admin`, `resources/css/admin.css` |
| API pública (opcional) | `/api/v1` | JSON, com chave de API | `app/Http/Controllers/Api/V1` |

## O caminho de um pedido

**Um visitante abre `/servicos`.**
`routes/web.php` (fallback) → `SitePageController` → `SiteContent::page()` procura a página publicada com esse caminho → `BlockRenderer` desenha cada bloco com a sua view de `resources/views/blocks/` → o layout `resources/views/site/default.blade.php` junta cabeçalho, menus, blocos e rodapé. Sem página inicial publicada, `/` mostra `resources/views/no-home-page.blade.php`.

**Um visitante envia o formulário de contacto.**
`POST /formularios/contacto` → `ContactFormController` (CSRF, campo isco, 5 por minuto por IP) → grava em `form_submissions` → `Notifications/ContactFormSubmitted` vai para a fila e avisa o email das Definições → o visitante volta à página, em `#contacto`, com a mensagem de sucesso.

**Alguém edita uma página no painel.**
`resources/views/admin.blade.php` carrega a app Vue → `views/PageEditorView.vue` lê a página por `page-builder/pagesApi.js` → `routes/api.php` → `Admin\PageController` → `Actions/SavePage` valida (com `Blocks/BlockValidator`), confirma o `edit_version` (409 se outra pessoa gravou), grava, cria uma versão, regista a atividade e dispara os webhooks. "Tornar página inicial" (`…/pages/{page}/home`) passa por `Actions/MakeHomePage`, que grava as duas páginas pelo `SavePage`.

**Alguém repõe ou apaga de vez no caixote.**
`views/TrashView.vue` (ecrã Caixote) → `routes/api.php` (`…/trash`) → `Admin\TrashController` (ver e repor: editores; apagar de vez: quem gere) → `Actions/RestoreTrashed` (endereço livre, histórico, webhooks) ou `Actions/PurgeTrashed` (versões, menus, relações; o ficheiro sai do disco). O `cms:media-purge` usa o mesmo `PurgeTrashed::media()` para os ficheiros com mais de 30 dias no caixote, e o "Apagar já" de Ficheiros (`DELETE …/media/{media}?purge=1`, `Admin\MediaController::destroy`) passa um ficheiro por ele sem esperar.

**Pré-visualização ao vivo.**
O editor abre um `iframe` com `/preview/pagina/{id}` (link assinado, 30 minutos) → `PreviewController::page`. A cada alteração envia o rascunho para `POST /api/admin/sites/{site}/preview/render` → `PreviewController::render` devolve o HTML dos blocos, que o editor troca dentro do `iframe`. Nada é gravado.

**Um front-end externo lê conteúdo.**
`/api/v1/...` → `Middleware/AuthenticateApiKey` (encontra o site pela chave, exige a permissão `read`) → `Api/V1/ContentController` ou `Api/V1/SiteController` → `Support/EntryQuery` aplica filtros e ordenação só a campos conhecidos.

**Qualquer resposta.**
`Middleware/SecurityHeaders` junta os cabeçalhos de segurança (e a Content-Security-Policy no painel). Os erros da API saem em português por `Support/ErrorMessages` (ligado em `bootstrap/app.php`).

## Pastas na raiz

| Pasta ou ficheiro | Para que serve |
| --- | --- |
| `app/` | Código PHP da aplicação (detalhe abaixo). |
| `bootstrap/app.php` | Liga as rotas, os middlewares, os proxies de confiança (`TRUSTED_PROXIES`) e o tratamento de erros. |
| `config/` | Configuração do Laravel. A do CMS está em `config/cms.php` (limites, ficheiros, webhooks, HSTS, palavra-passe da demonstração, modelos de página). Em `config/sanctum.php`, o endereço em que o painel foi aberto conta sempre como do painel, para a sessão funcionar noutra porta que não a do `APP_URL`. |
| `database/migrations/` | Criação das tabelas, descritas no modelo de dados de `ARQUITETURA.md`. |
| `database/factories/` | Dados falsos para os testes. |
| `database/seeders/` | Demonstração: `DatabaseSeeder` (site, utilizadores com palavra-passe aleatória, chave), `DemoContentSeeder` (páginas, menus, Definições, coleções e registos) e `DemoPoster` (cartazes PNG desenhados em PHP, sem GD; com o GD ganham as cópias mais pequenas, como um ficheiro enviado). Não correm em produção. |
| `docker/`, `docker-compose.yml` | Arranque com Docker (alternativa; o Mac do Tiago não usa Docker). |
| `docs/` | Esta documentação. |
| `lang/pt_PT/`, `lang/pt_PT.json` | Mensagens do servidor em português de Portugal (validação, entrada, palavra-passe, erros HTTP). |
| `packages/cms-client/` | SDK JavaScript para front-ends externos, com os seus testes. |
| `public/` | O que o servidor web serve diretamente: `index.php`, `build/` (CSS e JS compilados), `storage/` (ficheiros carregados, ligação criada por `storage:link`). O `robots.txt` já não é um ficheiro: vem da rota. |
| `resources/` | Views Blade, CSS, o JavaScript do site e o painel Vue (detalhe abaixo). |
| `routes/web.php` | Rotas do site: pré-visualização, `/admin`, formulário de contacto, `sitemap.xml`, `robots.txt`, `/` e todas as páginas. |
| `routes/api.php` | Rotas da API pública (`/api/v1`) e da API do painel (`/api/admin`). |
| `routes/console.php` | Tarefas agendadas: `cms:publish-scheduled` (cada minuto), `cms:media-purge` e `cms:activity-purge` (todos os dias). |
| `storage/` | Ficheiros carregados (`app/public/sites/...`), cache, sessões e registos de erro. Fora do Git. |
| `tests/Feature/` | 418 testes PHPUnit (3 só em PostgreSQL), um ficheiro por área; o `AdminResponsesTest` fixa o formato das respostas do painel. `tests/Concerns/BuildsCms.php` tem os atalhos para criar sites, membros, coleções, registos e chaves. |
| `tests/e2e/`, `playwright.config.js` | Testes ponta a ponta com o Playwright (`npm run e2e`), a 1280 e a 390 px: o site, o editor de páginas com a pré-visualização, a Aparência, os ficheiros e o caixote, os papéis, a verificação em dois passos, "Tornar página inicial" e duas pessoas na mesma página. `auth.setup.js` entra uma vez com cada conta; `support.js` tem os atalhos. Arrancam o CMS com uma base SQLite própria (`database/e2e.sqlite`) e a demonstração. |
| `.github/workflows/ci.yml` | CI em cada PR: PHPUnit em SQLite e em PostgreSQL 17, Pint, testes do SDK, build do painel e os testes ponta a ponta (Playwright), que guardam o relatório e o `laravel.log` quando falham. |
| `.claude/agents/` | Os papéis da equipa (arquiteto, backend, base de dados, design, front-end, testes, revisão). |
| `.claude/skills/` | Guias do Laravel Boost (boas práticas, testes, Tailwind). |
| `CLAUDE.md`, `AGENTS.md` | Regras para os agentes. |
| `README.md`, `NOVO-CLIENTE.md` | Instalação, API e guia para criar o projeto de um cliente (com a lista de verificação de produção). |
| `.env.example` | Modelo do `.env`. O `.env` verdadeiro fica fora do Git. |

## `app/`: o servidor

| Pasta | Ficheiros | O que fazem |
| --- | --- | --- |
| `Actions/` | `SavePage`, `MakeHomePage`, `SaveEntry`, `SaveMenu`, `ReorderPages`, `RestoreTrashed`, `PurgeTrashed` | A lógica de gravar. O painel, os seeders e os testes passam todos por aqui: validação, caminhos das páginas, versões, atividade e webhooks. `RestoreTrashed` e `PurgeTrashed` são o "Repor" e o "Apagar de vez" do caixote. |
| `Blocks/` | `Block` (base), `BlockRegistry` (encontra os componentes), `BlockValidator`, `BlockRenderer` e um ficheiro por componente (`HeroBlock`, `TextBlock`…) | Os componentes das páginas. Cada um declara nome, ícone, campos e um exemplo; a view tem o mesmo nome em `resources/views/blocks/`. |
| `Console/Commands/` | `NewClientDatabase` (`cms:novo-cliente`), `CreateAdmin` (`cms:admin`), `PublishScheduledEntries` (`cms:publish-scheduled`), `PurgeTrashedMedia` (`cms:media-purge`, esvazia o caixote dos ficheiros), `PurgeFailedSignIns` (`cms:activity-purge`), `DisableTwoFactor` (`cms:two-factor-off`, telemóvel perdido), `GenerateImageVariants` (`cms:media-variants`, cópias das imagens antigas) | Comandos de terminal. |
| `Fields/` | `FieldTypes` (os 17 tipos de campo, as suas regras e a limpeza de referências a coisas apagadas), `AcceptedMedia` (confirma que um campo de ficheiro recebe só imagens ou só vídeos, conforme o `accept`), `EntryDataValidator`, `HtmlCleaner` | Validação de campos e limpeza do texto rico (tira scripts e links perigosos). |
| `Http/Controllers/Admin/` | Um controlador por ecrã do painel: `Auth` (entrar, sair, a minha conta), `PasswordReset`, `Page`, `Entry`, `Collection`, `Media`, `Menu`, `SiteSettings`, `FormSubmission` (mensagens), `ApiKey`, `Webhook`, `SiteMember`, `User`, `Site`, `Block`, `Activity`, `Trash` (caixote), `AppearancePreview` (pré-visualização do ecrã Aparência, sem gravar), `TwoFactor` (ligar e desligar a verificação em dois passos em A minha conta, e o super admin desligá-la a outra conta) | A API do painel. Cada método confirma o papel com `authorizeSite()` (em `Controller.php`), valida no próprio controlador ou na sua Action e responde com os Resources de `Http/Resources/`. |
| `Http/Controllers/Api/V1/` | `ContentController` (coleções e registos), `SiteController` (páginas, menus, definições), `Concerns/PublicApiResponses` | A API pública, só de leitura. |
| `Http/Controllers/` | `SitePageController` (site público), `PreviewController` (pré-visualização), `ContactFormController` (formulário de contacto), `SitemapController` (`sitemap.xml` e `robots.txt`) | Páginas e respostas do site. |
| `Http/Resources/` | `AccountResource` (quem entrou, para o painel: login, `GET /me`, A minha conta), `SiteResource`, `UserResource`, `UserSummaryResource`, `ApiKeyResource`, `CollectionResource`, `FieldResource`, `EntryResource`, `EntryRevisionResource`, `PageResource`, `PageSummaryResource`, `PageRevisionResource`, `MenuResource`, `MenuItemResource`, `WebhookResource`, `WebhookDeliveryResource`, `ActivityResource`, `TrashItemResource` (uma linha do caixote: página, registo ou ficheiro) | O formato de cada modelo nas respostas do painel: a lista explícita de campos que sai (nunca o modelo inteiro). Uma coluna nova só aparece na API depois de entrar aqui. O `AdminResponsesTest` fixa estas listas. |
| `Http/Middleware/` | `AuthenticateApiKey`, `SecurityHeaders` | Chave de API; cabeçalhos de segurança e CSP do painel. |
| `Jobs/` | `SendWebhook`, `SendPasswordResetLink` | Trabalhos da fila: webhook assinado com novas tentativas; email de recuperação (em fila, para o tempo de resposta não revelar se a conta existe). |
| `Models/` | `Site`, `User`, `Page`, `PageRevision`, `ContentCollection`, `Field`, `Entry`, `EntryRevision`, `Media`, `Menu`, `MenuItem`, `ApiKey`, `Webhook`, `WebhookDelivery`, `ActivityLog`, `FormSubmission` | Uma classe por tabela. |
| `Notifications/` | `ContactFormSubmitted`, `ResetPassword` | Emails, com as views `resources/views/mail/notification*.blade.php`. |
| `Providers/AppServiceProvider.php` | | Limites de pedidos (API pública, entrada no painel, recuperar a palavra-passe). |
| `Settings/SiteSettings.php` | | Os campos das Definições do site, declarados no código. Cada grupo diz o ecrã onde aparece: Definições ou Aparência (`header`, `footer`). |
| `Support/` | `SiteContent` (o que o site e a API pública mostram), `EntryQuery` (filtros da API), `EntryPresenter` (formato dos registos), `Activity` (histórico e eventos de segurança), `MediaUsage` (onde um ficheiro é usado), `ErrorMessages` (erros em português), `PublicUrl` (endereço completo de uma página, sempre do `APP_URL`, para o sitemap e o `canonical`), `PasswordRules`, `Role` (o que cada papel pode), `Appearance` (a forma do cabeçalho e do rodapé, com os valores por omissão, como o layout a lê), `TwoFactor` (verificação em dois passos: segredo e QR, códigos de 6 algarismos usados uma só vez, códigos de recuperação), `ImageVariants` (cópias WebP mais pequenas das imagens, em `media.meta.variants`), `ResponsiveImage` (o `src` e o `srcset` de uma imagem do site) | Peças partilhadas. |
| `Webhooks/` | `WebhookEvents` (que evento disparar e quando), `WebhookUrlGuard` (só endereços públicos, com o IP fixado no pedido), `QueuedDeliveries` (entregas à espera, para avisar quando o worker não corre) | |

## `resources/`: o que se vê

| Pasta ou ficheiro | O que faz |
| --- | --- |
| `views/site/default.blade.php` | Layout das páginas do site, pensado primeiro para o telemóvel: `<head>` com SEO e as cores das Definições, "Saltar para o conteúdo", cabeçalho, blocos (cada um com o seu contentor) e rodapé. |
| `views/site/_header.blade.php`, `_footer.blade.php` | O cabeçalho nas 4 formas (clássico, centrado, flutuante, ecrã inteiro, com barra de aviso e botão opcional) e o rodapé nas 3 (simples, colunas, grande), conforme `$appearance`. Peças: `_header-menu`, `_header-toggle`, `_logo`, `_social-icon`. |
| `views/site/_menu-item.blade.php` | Uma ligação de menu e os seus submenus (acordeão no telemóvel, lista suspensa no computador). |
| `views/blocks/*.blade.php` | O HTML de cada componente, entre eles o `slideshow` (fotografias e vídeos). `_button`, `_image` e `_heading` são peças partilhadas. |
| `views/no-home-page.blade.php` | O que `/` mostra enquanto não há página inicial publicada. |
| `views/mail/` | Molde dos emails (HTML e texto). |
| `views/admin.blade.php` | A página vazia onde o painel Vue arranca (com o nonce da CSP). |
| `css/app.css`, `css/site/` | Tipos de letra (Inter Tight e Inter), cores, escala de letra fluída, contentor e espaço entre blocos, foco visível; `site/header.css`, `footer.css` e `slideshow.css` para as formas do cabeçalho e do rodapé e para o carrossel. |
| `js/app.js`, `js/site/` | `header.js`: o menu do site (abrir, fechar, Esc, submenus, ecrã inteiro com o foco preso) e o cabeçalho fixo que fica sólido ao descer. `slideshow.js`: o carrossel (passar sozinho, pausa, setas, deslizar, vídeos), que também arranca nos blocos que o editor troca. O site funciona sem eles. |
| `css/admin.css` | Tokens do painel (cores, modo escuro, botões, campos, `.table-cards`, alvos de toque). |
| `js/admin/main.js`, `App.vue`, `router.js` | Arranque do painel e lista de ecrãs. |
| `js/admin/api.js` | Todos os pedidos ao servidor (cookie de sessão e CSRF). |
| `js/admin/session.js`, `theme.js`, `text.js`, `fieldTypes.js`, `activity.js` | Quem entrou e os seus papéis; tema claro, automático e escuro; textos partilhados; tipos de campo; frases do histórico ("Ana publicou a página Serviços", "Ana repôs a página Sobre"). `notify()` mostra o aviso no canto (4 segundos, ou a duração pedida). |
| `js/admin/views/` | Um ficheiro por ecrã: `HomeView` (Início, com atalhos e atividade), `PagesView`, `PageEditorView`, `EntriesView`, `EntryEditView`, `CollectionsView`, `CollectionBuilderView`, `MediaView`, `MessagesView`, `TrashView` (Caixote: ver, repor e apagar de vez; cartões no telemóvel), `MenusView`, `AppearanceView` (forma do cabeçalho e do rodapé, com pré-visualização), `SettingsView`, `ApiKeysView`, `WebhooksView`, `MembersView`, `UsersView` (com "Desligar dois passos"), `AccountView` (com a verificação em dois passos, em `components/TwoFactorSection`), `LoginView` (com o passo do código), `ForgotPasswordView`, `ResetPasswordView`. |
| `js/admin/components/` | Campos reutilizáveis (`FieldInput`, `RichText`, `MediaPicker`, `RelationInput`, `RepeaterInput`, `BlocksInput`, `JsonInput`), `AppShell` (barra lateral, gaveta no telemóvel e moldura), ficheiros em uso (`MediaUsageList`, `MediaUsageDialog`, `MediaDeleteDialog`, que diz que o ficheiro fica no Caixote, `MediaSummary`), `AppearancePreview` e `LayoutThumb` (pré-visualização e miniaturas das formas na Aparência), `MediaThumb`, `GuestCard`, `StatusDot`, `ErrorText` e `ui/` (`Icon`, `Modal`, `MenuButton`, `ThemeSwitch`, `ToggleSwitch`). |
| `js/admin/page-builder/` | O editor de páginas: `editorState.js` (página em edição, desfazer), `PreviewFrame.vue`, `StructureList.vue`, `BlockCatalog.vue`, `BlockThumb.vue`, `pagesApi.js`. Tudo vem da API real. |

## Base de dados

Em desenvolvimento e em produção é **PostgreSQL 17**. Os testes correm em SQLite na memória (rápido e nunca mexe na tua base local) e, no CI, também em PostgreSQL. As tabelas e colunas estão descritas em [`ARQUITETURA.md`](ARQUITETURA.md#modelo-de-dados).
