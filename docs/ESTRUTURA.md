# Estrutura do projeto: que ficheiro faz o quê

Mapa das pastas e ficheiros do `main` a 13 de dezembro de 2026. As funcionalidades estão em [`FUNCIONALIDADES.md`](FUNCIONALIDADES.md).

## A ideia em três peças

O projeto é **uma só aplicação Laravel** com três partes que partilham a mesma base de dados:

| Peça | Endereço | Feita com | Pasta principal |
| --- | --- | --- | --- |
| Site público do cliente | `/`, `/servicos`, `/contactos`… | Blade e Tailwind, desenhado no servidor | `resources/views/site`, `resources/views/blocks` |
| Painel de administração | `/admin` | Vue 3 e Tailwind, fala com o servidor por `/api/admin` | `resources/js/admin` |
| API pública (opcional) | `/api/v1` | JSON, com chave de API | `app/Http/Controllers/Api/V1` |

## O caminho de um pedido

**Um visitante abre `/servicos`.**
`routes/web.php` (fallback) → `SitePageController` → `SiteContent::page()` procura a página publicada com esse caminho → `BlockRenderer` desenha cada bloco com a sua view de `resources/views/blocks/` → o layout `resources/views/site/default.blade.php` junta cabeçalho, menus, blocos e rodapé.

**Alguém edita uma página no painel.**
`resources/views/admin.blade.php` carrega a app Vue → `views/PageEditorView.vue` lê a página por `page-builder/pagesApi.js` → `routes/api.php` → `Admin\PageController` → `Actions/SavePage` valida (com `Blocks/BlockValidator`), grava, cria uma versão, regista a atividade e dispara os webhooks.

**Pré-visualização ao vivo.**
O editor abre um `iframe` com `/preview/pagina/{id}` (link assinado, 30 minutos) → `PreviewController::page`. A cada alteração envia o rascunho para `POST /api/admin/sites/{site}/preview/render` → `PreviewController::render` devolve o HTML dos blocos, que o editor troca dentro do `iframe`. Nada é gravado.

**Um front-end externo lê conteúdo.**
`/api/v1/...` → `Middleware/AuthenticateApiKey` (encontra o site pela chave) → `Api/V1/ContentController` ou `Api/V1/SiteController` → `Support/EntryQuery` aplica filtros e ordenação só a campos conhecidos.

## Pastas na raiz

| Pasta ou ficheiro | Para que serve |
| --- | --- |
| `app/` | Código PHP da aplicação (detalhe abaixo). |
| `bootstrap/app.php` | Liga as rotas, os middlewares e o tratamento de erros. |
| `config/` | Configuração do Laravel. A do CMS está em `config/cms.php` (limites da API, ficheiros, webhooks, modelos de página). |
| `database/migrations/` | Criação das tabelas. As do CMS estão descritas no modelo de dados de `ARQUITETURA.md`. |
| `database/factories/` | Dados falsos para os testes. |
| `database/seeders/` | Dados de demonstração: `DatabaseSeeder` (site, utilizadores, chave) e `DemoContentSeeder` (coleções e registos). |
| `docker/`, `docker-compose.yml` | Arranque com Docker (alternativa; o Mac do Tiago não usa Docker). |
| `docs/` | Esta documentação. |
| `packages/cms-client/` | SDK JavaScript para front-ends externos, com os seus testes. |
| `public/` | O que o servidor web serve diretamente: `index.php`, `build/` (painel compilado), `storage/` (ficheiros carregados, ligação criada por `storage:link`). |
| `resources/` | Views Blade, CSS e o painel Vue (detalhe abaixo). |
| `routes/web.php` | Rotas do site: pré-visualização, `/admin`, `/` e todas as páginas. |
| `routes/api.php` | Rotas da API pública (`/api/v1`) e da API do painel (`/api/admin`). |
| `routes/console.php` | Tarefas agendadas (`cms:publish-scheduled` a cada minuto). |
| `storage/` | Ficheiros carregados (`app/public/sites/...`), cache, sessões e registos de erro. Fora do Git. |
| `tests/Feature/` | 161 testes PHPUnit (3 só em PostgreSQL), um ficheiro por área. `tests/Concerns/BuildsCms.php` tem os atalhos para criar sites, coleções e registos. |
| `.github/workflows/ci.yml` | CI: testes em SQLite e PostgreSQL 17, Pint e testes do SDK em cada PR. |
| `.claude/agents/` | Os papéis da equipa (arquiteto, backend, base de dados, design, front-end, testes, revisão). |
| `.claude/skills/` | Guias do Laravel Boost (boas práticas, testes, Tailwind). |
| `CLAUDE.md`, `AGENTS.md` | Regras para os agentes. |
| `README.md`, `NOVO-CLIENTE.md` | Instalação e guia para criar o projeto de um cliente. |
| `.env.example` | Modelo do `.env`. O `.env` verdadeiro fica fora do Git. |

## `app/`: o servidor

| Pasta | Ficheiros | O que fazem |
| --- | --- | --- |
| `Actions/` | `SavePage`, `SaveEntry`, `SaveMenu`, `ReorderPages` | A lógica de gravar. O painel, os seeders e os testes passam todos por aqui: validação, caminhos das páginas, versões, atividade e webhooks. |
| `Blocks/` | `Block` (base), `BlockRegistry` (encontra os componentes), `BlockValidator`, `BlockRenderer` e um ficheiro por componente (`HeroBlock`, `TextBlock`…) | Os componentes das páginas. Cada um declara nome, ícone e campos; a view tem o mesmo nome em `resources/views/blocks/`. |
| `Console/Commands/` | `NewClientDatabase` (`cms:novo-cliente`), `CreateAdmin` (`cms:admin`), `PublishScheduledEntries` (`cms:publish-scheduled`) | Comandos de terminal. |
| `Fields/` | `FieldTypes` (os 17 tipos de campo e as suas regras), `EntryDataValidator`, `HtmlCleaner` | Validação de campos e limpeza do texto rico (tira scripts e links perigosos). |
| `Http/Controllers/Admin/` | Um controlador por ecrã do painel: `Auth`, `Page`, `Entry`, `Collection`, `Media`, `Menu`, `SiteSettings`, `ApiKey`, `Webhook`, `SiteMember`, `User`, `Site`, `Block`, `Activity` | A API do painel. Cada método confirma o papel com `authorizeSite()` (em `Controller.php`). |
| `Http/Controllers/Api/V1/` | `ContentController` (coleções e registos), `SiteController` (páginas, menus, definições), `Concerns/PublicApiResponses` | A API pública, só de leitura. |
| `Http/Controllers/` | `SitePageController` (site público), `PreviewController` (pré-visualização), `DemoSiteController` (site de demonstração antigo em `/`) | Páginas HTML. |
| `Http/Middleware/` | `AuthenticateApiKey` | Lê a chave de API do cabeçalho e encontra o site. |
| `Jobs/` | `SendWebhook` | Envia um webhook assinado, com novas tentativas. Corre no worker da fila. |
| `Models/` | `Site`, `User`, `Page`, `PageRevision`, `ContentCollection`, `Field`, `Entry`, `EntryRevision`, `Media`, `Menu`, `MenuItem`, `ApiKey`, `Webhook`, `WebhookDelivery`, `ActivityLog`, `FormSubmission` | Uma classe por tabela. |
| `Providers/AppServiceProvider.php` | | Limites de pedidos (API pública e entrada no painel). |
| `Settings/SiteSettings.php` | | Os campos das Definições do site, declarados no código. |
| `Support/` | `SiteContent` (o que o site e a API pública mostram), `EntryQuery` (filtros da API), `EntryPresenter` (formato dos registos), `Activity` (histórico), `Role` (o que cada papel pode) | Peças partilhadas. |
| `Webhooks/` | `WebhookEvents` (que evento disparar e quando), `WebhookUrlGuard` (impede webhooks para a rede interna) | |

## `resources/`: o que se vê

| Pasta ou ficheiro | O que faz |
| --- | --- |
| `views/site/default.blade.php` | Layout das páginas do site: `<head>` com SEO, cabeçalho com o menu do topo, blocos, rodapé com contactos, menu do rodapé e redes sociais. |
| `views/site/_menu-item.blade.php` | Uma ligação de menu e os seus submenus. |
| `views/blocks/*.blade.php` | O HTML de cada componente. `_button` e `_image` são peças partilhadas. |
| `views/demo.blade.php` | O site de demonstração antigo, de uma só página, feito a partir das coleções. |
| `views/admin.blade.php` | A página vazia onde o painel Vue arranca. |
| `css/app.css` | Tipos de letra e cores do site público. |
| `css/admin.css` | Tokens do painel (cores, modo escuro, botões, campos). |
| `js/admin/main.js`, `App.vue`, `router.js` | Arranque do painel e lista de ecrãs. |
| `js/admin/api.js` | Todos os pedidos ao servidor (cookie de sessão e CSRF). |
| `js/admin/session.js` | Quem entrou, os seus papéis e avisos. |
| `js/admin/views/` | Um ficheiro por ecrã: `LoginView`, `PagesView`, `PageEditorView`, `EntriesView`, `EntryEditView`, `CollectionsView`, `CollectionBuilderView`, `MediaView`, `MenusView`, `SettingsView`, `ApiKeysView`, `WebhooksView`, `MembersView`, `UsersView`, `HomeView` (só redireciona para Páginas). |
| `js/admin/components/` | Campos reutilizáveis (`FieldInput`, `RichText`, `MediaPicker`, `RelationInput`, `RepeaterInput`, `BlocksInput`, `JsonInput`), `AppShell` (barra lateral e moldura) e `ui/` (ícones, janela, tema). |
| `js/admin/page-builder/` | O editor de páginas: `editorState.js` (página em edição, desfazer), `PreviewFrame.vue`, `StructureList.vue`, `BlockCatalog.vue`, `pagesApi.js`. `demoBlocks.js` e `demoRenderer.js` são dados falsos a retirar (D4). |

## Base de dados

Em desenvolvimento e em produção é **PostgreSQL 17**. Os testes correm em SQLite na memória (rápido e nunca mexe na tua base local) e, no CI, também em PostgreSQL. As tabelas e colunas estão descritas em [`ARQUITETURA.md`](ARQUITETURA.md#modelo-de-dados).
