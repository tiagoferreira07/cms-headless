# CMS Headless

CMS headless em Laravel, feito para servir de **base para cada cliente**. Mostras esta base ao cliente, depois copias o repositório para um projeto só dele e fazes o design à medida. Cada cliente tem o seu código, a sua base de dados e o seu servidor.

Cada instalação tem um site, com páginas montadas com componentes, menus, definições, coleções (tipos de conteúdo criados no painel), registos, ficheiros e chaves de API. O site público em `/` mostra as páginas publicadas, e qualquer outro frontend (HTML/JS, React, Next.js, Vue…) lê o mesmo conteúdo pela API.

Para começar um cliente novo, segue o guia [NOVO-CLIENTE.md](NOVO-CLIENTE.md).

## Stack

- Laravel 13 · PHP 8.4
- PostgreSQL 17 (JSONB para os campos dinâmicos), em desenvolvimento e em produção. Os testes correm em SQLite na memória e, no CI, também em PostgreSQL.
- Filas, cache e sessões na base de dados (Redis é opcional)
- Sanctum (sessão do painel e tokens para scripts)

## Arrancar

### Sem Docker (o mais rápido)

Precisas de PHP 8.4 (com as extensões GD, com WebP, e exif, para as cópias mais pequenas das imagens), Composer, Node 20 ou mais recente e **PostgreSQL 17**. No Mac, o PostgreSQL vem do Homebrew:

```bash
brew install postgresql@17          # só da primeira vez
brew services start postgresql@17   # arranca agora e sempre que ligas o Mac
```

Cria a base de dados e o utilizador do projeto (uma vez):

```bash
createuser --pwprompt cms           # escolhe uma palavra-passe
createdb --owner=cms cms_headless
```

Depois, na pasta do projeto:

```bash
cp .env.example .env                # e escreve a palavra-passe em DB_PASSWORD
composer run setup                  # chave, tabelas, dados de demonstração, painel
php artisan serve
```

| O quê | Onde |
|---|---|
| Site de demonstração | http://localhost:8000 |
| Painel | http://localhost:8000/admin (`admin@example.test` ou `editor@example.test`, com a palavra-passe que o `composer run setup` mostra no terminal, ou a de `CMS_DEMO_PASSWORD`) |
| Base de dados no DBeaver | Nova ligação **PostgreSQL**: anfitrião `127.0.0.1`, porta `5432`, base de dados `cms_headless`, utilizador `cms` e a palavra-passe do `.env` |

Para apagar tudo e voltar aos dados de demonstração: `composer run demo`.

Para confirmar que o projeto está a usar o PostgreSQL: `php artisan db:show` mostra `PostgreSQL` e a base `cms_headless`. Os testes (`php artisan test`) usam sempre uma base SQLite na memória, por isso nunca apagam os teus dados.

Para um cliente novo, o comando `php artisan cms:novo-cliente "Nome"` cria uma base de dados e um utilizador só desse cliente (ver [NOVO-CLIENTE.md](NOVO-CLIENTE.md)).

### Com Docker (PostgreSQL)

Precisas só do Docker Desktop. Na pasta do projeto:

```bash
./docker/setup.sh
```

O script cria o `.env`, gera a chave da app, arranca os contentores, instala as dependências, cria as tabelas, carrega os dados de demonstração e compila o painel. Pelo caminho mostra a palavra-passe dos utilizadores de demonstração e a chave da API. Podes corrê-lo outra vez sempre que quiseres: não apaga dados. Para voltar aos dados de demonstração do zero, usa `./docker/setup.sh --fresh`.

| O quê | Onde |
|---|---|
| Site de demonstração | http://localhost:8080 |
| Painel | http://localhost:8080/admin (`admin@example.test` ou `editor@example.test`, com a palavra-passe que o script mostra no terminal, ou a de `CMS_DEMO_PASSWORD`) |
| Base de dados no browser (Adminer) | http://localhost:8081 · sistema **PostgreSQL**, servidor `db`, utilizador `cms`, palavra-passe em `DB_PASSWORD` no `.env`, base de dados `cms` |
| Base de dados numa app (TablePlus, DBeaver…) | `localhost:5433`, com os mesmos dados |
| Emails de teste | http://localhost:8025 |

O `docker compose up` também arranca o worker da fila (`queue`) e o agendador (`scheduler`), que os webhooks, os emails (formulário de contacto, recuperar a palavra-passe), a publicação agendada e a limpeza do caixote dos ficheiros precisam. Reiniciam sozinhos até o `composer install` e as migrações estarem feitos. O worker não recarrega código: depois de mudar um job, corre `docker compose restart queue`.

Para parar: `docker compose down`. Os dados ficam guardados num volume do Docker; `docker compose down -v` apaga-os.

O PostgreSQL do contentor só lê a palavra-passe (`DB_PASSWORD`) quando o volume é criado. Se recriares o `.env` e o `migrate` falhar com "password authentication failed", apaga o volume com `docker compose down -v` (perdes os dados do Docker) e corre outra vez `./docker/setup.sh`.

### Painel de administração

O painel é uma app Vue 3 em `/admin` (ex.: http://localhost:8000/admin). Precisa de Node 20 ou mais recente para compilar:

```bash
npm install
npm run build      # ou "npm run dev" enquanto desenvolves
```

O painel entra com um cookie de sessão (httpOnly), por isso nunca há tokens guardados no browser. Os tokens Sanctum continuam disponíveis para scripts e integrações.

O seeder cria dados de demonstração **só fora de produção**, e só se o site ainda não tiver coleções nem páginas:

- o site do estúdio fictício **Oficina Norte**, ou com o nome de `CMS_SITE_NAME`;
- o admin `admin@example.test` e a editora `editor@example.test`, com a mesma palavra-passe. Se definires `CMS_DEMO_PASSWORD` no `.env`, é essa. Se não, é aleatória e aparece uma só vez no terminal, por isso muda sempre que a demonstração é carregada de novo. Assim, uma demonstração posta online nunca fica com uma palavra-passe que toda a gente conhece;
- as páginas **Início**, **Serviços** (com a subpágina **Sites e lojas online**), **Trabalhos**, **Sobre** e **Contactos**, publicadas e montadas com todos os componentes; uma página agendada (**Formação**, para a semana seguinte) e uma em rascunho (**Recrutamento**);
- os menus `topo` (com um submenu em Serviços) e `rodape`, e as **Definições** preenchidas (contactos, redes sociais e SEO por omissão; o email usa um domínio `.example`, para que as mensagens de uma demonstração online nunca cheguem a uma caixa real);
- as coleções **Trabalhos**, **Equipa** e **Notícias** (com um autor da equipa e um rascunho), que as páginas e a API leem;
- imagens de exemplo (cartazes geométricos desenhados em PHP, sem GD), guardadas na biblioteca de ficheiros;
- uma chave de API, que aparece no terminal.

O conteúdo de demonstração está em `database/seeders/DemoContentSeeder.php`. É só dados: podes mudá-lo ou apagá-lo à vontade. Sem página inicial publicada (por exemplo, numa instalação sem `--seed`), `/` mostra só o aviso "Este site ainda não tem página inicial.", que os motores de pesquisa ignoram.

Em produção, cria o primeiro admin assim (se o site ainda não existir, é criado nesse momento):

```bash
php artisan cms:admin tu@exemplo.pt --name="O teu nome"
```

Se alguém perder o telemóvel da verificação em dois passos e os códigos de recuperação, um super admin desliga-a em Utilizadores. Se for o único super admin, no servidor:

```bash
php artisan cms:two-factor-off tu@exemplo.pt
```

## A base de dados

É PostgreSQL. Vês as tabelas no DBeaver (sem Docker: `127.0.0.1:5432`; com Docker: `localhost:5433` ou o Adminer em http://localhost:8081). As principais:

| Tabela | O que guarda |
|---|---|
| `sites` | O site do cliente (uma linha) |
| `users`, `site_user` | Contas do painel e o papel de cada uma no site |
| `collections`, `fields` | Os tipos de conteúdo e os seus campos, criados no painel |
| `entries` | O conteúdo. Os campos ficam em JSON na coluna `data` |
| `entry_revisions` | O histórico de cada registo |
| `media` | Ficheiros carregados (o ficheiro em si fica em `storage/app/public`) |
| `api_keys` | Chaves de API (só o hash) |
| `webhooks`, `webhook_deliveries` | Webhooks e as suas entregas |

### Cópias de segurança

`php artisan cms:backup` copia a base de dados inteira para `storage/app/private/backups` (nunca é servida pelo site). O agendador corre-o todos os dias às 03:00, e cada cópia nova apaga as que têm mais de 14 dias (`CMS_BACKUP_KEEP_DAYS`); só apaga ficheiros com o nome que ele dá (`nome-do-site-AAAA-MM-DD-HHMMSS`). Se a cópia falhar, o comando acaba com erro, escreve-o em `storage/logs` e não apaga nenhuma das antigas. Para guardar as cópias fora do servidor, aponta `CMS_BACKUP_DISK` para um disco S3. Os ficheiros enviados no painel não vão na cópia: ficam no disco dos ficheiros (`CMS_MEDIA_DISK`) e copiam-se com ele.

- **PostgreSQL:** usa o `pg_dump`, que tem de ser da mesma versão do servidor (17). No Mac com o Homebrew, o `pg_dump` do `postgresql@17` costuma não estar no PATH: põe `CMS_PG_DUMP=/opt/homebrew/opt/postgresql@17/bin/pg_dump` no `.env`. A cópia fica no formato do `pg_dump` (`.dump`, já comprimida).
- **SQLite:** uma cópia do ficheiro (`.sqlite.gz`).

Para repor uma cópia do PostgreSQL numa base de dados (apaga o que lá estiver):

```bash
pg_restore --clean --if-exists --no-owner -d padaria_silva storage/app/private/backups/padaria-silva-2026-12-18-030000.dump
```

Experimenta primeiro numa base de dados vazia (`createdb teste_copia` e `-d teste_copia`): uma cópia só vale se der para a repor.

## Testes

```bash
php artisan test     # PHPUnit: SQLite na memória, não mexe na tua base de dados
npm run e2e          # ponta a ponta (Playwright): o painel e o site num navegador, a 1280 e a 390 px
```

Os testes ponta a ponta (`tests/e2e`, configuração em `playwright.config.js`) arrancam o CMS em http://127.0.0.1:8123 com uma base SQLite só deles (`database/e2e.sqlite`), carregam a demonstração e usam o Chromium. Precisam do `npm run build` antes e, uma vez por computador, de `npx playwright install chromium` (descarrega o navegador, cerca de 150 MB). No CI correm sempre. Com `E2E_BASE_URL` usam um CMS que já esteja a correr noutro endereço, com a demonstração carregada com `CMS_DEMO_PASSWORD=e2e-Demo-Senha-2026` (atenção: os testes mudam os dados dele), e com `PLAYWRIGHT_CHROMIUM_EXECUTABLE` outro Chromium já instalado. Cada volta deixa as imagens da demonstração numa pasta nova em `storage/app/public/sites/`; podes apagar as antigas.

## Conceitos

| Conceito | O que é |
|---|---|
| **Site** | O site do cliente. Há um por instalação, e tudo o resto pertence a ele. A API não cria nem apaga sites. |
| **Membro** | Um utilizador com acesso ao site, com o papel `owner` (gere tudo), `editor` (edita conteúdo e media) ou `viewer` (só vê). O **super admin** (tu) gere tudo e cria utilizadores. |
| **Coleção** | Um tipo de conteúdo ("Projetos", "Blog"), do tipo `collection` (vários registos) ou `singleton` (um só, ex.: "Contactos"). |
| **Campo** | `text`, `textarea`, `richtext`, `number`, `boolean`, `date`, `datetime`, `email`, `url`, `select`, `media`, `relation`, `json`, `blocks` |
| **Registo** | O conteúdo de uma coleção. Fica em JSON (`entries.data`), validado pelos campos da coleção. Cada gravação cria uma revisão (guardam-se as últimas 50). |
| **Chave de API** | Dá ao frontend acesso de leitura a um site. Habilidades: `read`, que todos os pedidos precisam, e `preview` para ver também rascunhos. |

Criar uma coleção nova **não altera a base de dados**: só se acrescentam linhas em `collections` e `fields`.

## API pública (`/api/v1`)

A descrição OpenAPI 3.1 desta API está em [`docs/openapi.json`](docs/openapi.json) (para gerar um cliente, importar no Postman ou dar a um agente), e com o CMS a correr em `/docs/api`, numa página onde se pode experimentar cada pedido. A página só abre num computador local (`APP_ENV=local`), porque carrega o visualizador de um CDN; num servidor dá 403, e serve o ficheiro do repositório. O `servers` do ficheiro aponta para `http://localhost:8000`: troca-o pelo endereço do site ao gerar um cliente. É gerada a partir do código pelo [Scramble](https://scramble.dedoc.co): depois de mudar a API, corre `php artisan scramble:export` (um teste falha se o ficheiro ficar desatualizado).

Envia a chave em `Authorization: Bearer <chave>` ou em `X-Api-Key: <chave>`. Chaves no URL são recusadas, porque os URLs ficam em logs. A chave precisa da habilidade `read`: sem ela, a resposta é `403`.

As respostas levam `Cache-Control: private, max-age=60` (o tempo vem de `CMS_API_CACHE_SECONDS`). O navegador pode guardá-las, mas um CDN ou um proxy partilhado não, porque cada resposta foi pedida com uma chave. Os rascunhos (`preview=1`) nunca ficam em cache.

```
GET /api/v1/collections                      coleções e campos do site
GET /api/v1/content/{coleção}                lista (ou o objeto, num singleton)
GET /api/v1/content/{coleção}/{slug-ou-id}   um registo
```

Parâmetros da lista:

| Parâmetro | Exemplo |
|---|---|
| Filtro (igual) | `filter[category]=web` |
| Operadores | `filter[year][gte]=2025` — `eq ne gt gte lt lte contains in null` |
| Vários valores | `filter[category][in]=web,app` |
| Ordenação | `sort=-published_at,title` (`-` = descendente) |
| Paginação | `page=2&per_page=20` (máx. 100) |
| Escolher campos | `fields=title,image` |
| Expandir relações | `include=author` |
| Rascunhos | `preview=1` (só com uma chave que tenha a habilidade `preview`): páginas e registos ainda não publicados. As alterações gravadas numa página já publicada só aparecem no painel. |

Os campos `media` vêm já como objeto (`url`, `alt`, `width`, `height`…). As imagens JPEG, PNG e WebP trazem também `variants`: cópias em WebP mais estreitas que o original (480, 960, 1600 e 2400 px de largura, só as que forem menores), `[{ "url", "width", "height" }]`, para um `srcset`. Só se aceitam filtros e ordenações por campos da coleção ou por `id`, `slug`, `published_at`, `created_at` e `updated_at`.

Exemplo em JavaScript:

```js
const res = await fetch('https://cms.exemplo.pt/api/v1/content/projects?sort=-year', {
  headers: { Authorization: 'Bearer cms_xxxxxxxx_…' },
});
const { data, meta } = await res.json();
```

## API de administração (`/api/admin`)

É a API que o painel usa. Começa com `POST /api/admin/login` (`email`, `password`), que devolve um token Sanctum válido por 7 dias. Os pedidos seguintes levam `Authorization: Bearer <token>`. Se a conta tiver a verificação em dois passos ligada, a primeira resposta é só `{"two_factor": true}`: repete-se o pedido com `code` (os 6 algarismos da aplicação) ou `recovery_code`.

```
GET  me · PATCH me (a minha conta) · POST logout
POST forgot-password · reset-password              (sem sessão: link por email para mudar a palavra-passe)
     users                                          (super admin)
     sites, sites/{site}                            (ver e mudar o nome; não se criam sites)
     sites/{site}/members[/{user}]                  (owner)
     sites/{site}/api-keys[/{id}]                   (owner; a chave só aparece ao criar)
     sites/{site}/collections[/{id}]                (ver: todos; alterar: owner)
     sites/{site}/collections/{id}/entries[/{id}]   (ver: todos; alterar: editor+)
     …/entries/{id}/revisions · …/revisions/{id}/restore
     sites/{site}/media[/{id}]                      (upload: campo "file"; apagar vai para o caixote, 409 se estiver em uso)
     sites/{site}/media/{id}/usage                  (páginas, registos e definições que usam o ficheiro)
     sites/{site}/submissions[/{id}]                (mensagens do formulário de contacto; ver: todos; alterar: editor+)
     sites/{site}/trash · trash/{type}/{id}/restore (caixote: páginas, registos e ficheiros apagados; ver e repor: editor+)
DELETE sites/{site}/trash/{type}/{id}               (apagar de vez: owner)
```

O contrato completo das páginas, componentes, menus, definições, mensagens, caixote e histórico está em [`docs/api-admin-paginas.md`](docs/api-admin-paginas.md).

Exemplo de criação de uma coleção:

```json
POST /api/admin/sites/{site}/collections
{
  "name": "Projetos",
  "handle": "projetos",
  "settings": { "slug_from": "titulo" },
  "fields": [
    { "handle": "titulo", "label": "Título", "type": "text", "is_required": true },
    { "handle": "imagem", "label": "Imagem", "type": "media", "options": { "accept": "image" } },
    { "handle": "link",   "label": "Link",   "type": "url" }
  ]
}
```

Na atualização, `fields` é a lista completa: os campos são sincronizados pelo `handle`, e os que faltam na lista são apagados.

## Webhooks

Avisam outros serviços quando o conteúdo muda: por exemplo, para reconstruir um site estático (Vercel, Netlify) ou limpar uma cache. Configuram-se no painel, em **Webhooks** (só owners).

- **Eventos:** `entry.created`, `entry.updated`, `entry.published`, `entry.unpublished`, `entry.deleted`, `collection.saved`, `collection.deleted`, `media.uploaded`, `media.deleted`. O botão "Enviar teste" manda um `ping`.
- **`entry.published`** sai quando o registo fica visível na API, incluindo os agendados: o comando `cms:publish-scheduled` corre a cada minuto e anuncia cada registo uma única vez.
- **Payload:** só ids e metadados (`site`, `entry.id`, `collection`, `slug`, `status`…), nunca o conteúdo, para que rascunhos não saiam por um webhook.
- **Assinatura:** cabeçalhos `X-CMS-Event`, `X-CMS-Delivery` (igual nas novas tentativas), `X-CMS-Timestamp` e `X-CMS-Signature: sha256=HMAC_SHA256(segredo, "{timestamp}.{corpo}")`. O SDK verifica-a com `verifyWebhook()`.
- **Entregas:** vão para uma fila, com 4 tentativas (depois de 30 s, 2 min e 10 min). Ficam registadas as últimas 100 por webhook, com código de resposta e tempo, e podes vê-las no painel.
- **Proteção:** só `https://` e endereços públicos, para que um webhook não possa ser usado para chegar à rede interna do servidor. O pedido liga-se ao IP que foi verificado, por isso o DNS não pode responder outro endereço entre a verificação e o envio. Um domínio sem endereço é recusado (numa entrega, tenta outra vez mais tarde). Em desenvolvimento, `CMS_WEBHOOKS_ALLOW_PRIVATE=true` permite `http://localhost`.

Os webhooks e os emails precisam de um worker da fila, e a publicação agendada e o caixote dos ficheiros do agendador. Com Docker já estão a correr (serviços `queue` e `scheduler`); sem Docker:

```bash
php artisan queue:work
```

```bash
php artisan schedule:work
```

Em produção, o `queue:work` corre num supervisor (ou num serviço do Docker) e o agendador num cron com `* * * * * php artisan schedule:run`. Os exemplos completos, e o resto da lista de verificação de produção (HTTPS, `.env`, cópias de segurança, atualizações), estão no passo 7 de [NOVO-CLIENTE.md](NOVO-CLIENTE.md#7-pôr-em-produção).

## SDK em JavaScript

Está em [`packages/cms-client`](packages/cms-client/README.md): um cliente para a API pública (`list`, `get`, `single`, `all`, `collections`, com tipos TypeScript) e o `verifyWebhook()`. Não tem dependências.

```js
import { createClient } from '@cms-headless/client';

const cms = createClient({ url: 'https://cms.exemplo.pt', apiKey: process.env.CMS_API_KEY });
const { data } = await cms.list('projetos', { filter: { ano: { gte: 2025 } }, sort: '-ano' });
```

## Segurança

- Palavras-passe com hash bcrypt. Mínimo de 12 caracteres, com letras e números.
- Login limitado a 5 tentativas por minuto (por email e IP). Os tokens expiram. Mudar a palavra-passe termina todas as sessões.
- Cada utilizador muda o seu nome, email e palavra-passe em "A minha conta" (o email e a palavra-passe pedem a palavra-passe atual). Quem a esqueceu pede um link por email, válido 60 minutos; a resposta nunca diz se o email tem conta.
- Chaves de API guardadas só como hash SHA-256. Podem ser revogadas e ter data de expiração. Limite de 120 pedidos por minuto por chave.
- Isolamento entre sites: a API pública obtém o site **a partir da chave**, nunca do URL. No painel, as rotas encadeadas (`scopeBindings`) impedem chegar a recursos de outro site através de um site teu. Quem não é membro de um site recebe 404.
- O `richtext` e o texto dentro dos `blocks` são limpos com o Symfony HtmlSanitizer, que remove scripts, handlers `on*` e links `javascript:`.
- Uploads: só tipos permitidos (sem SVG, que pode conter scripts), nomes de ficheiro aleatórios, uma pasta por site.
- Filtros e ordenações só aceitam campos conhecidos, por isso nada do pedido chega ao SQL sem validação.

## Estrutura

```
app/Http/Controllers/SitePageController.php   site público: as páginas publicadas, pelo endereço
resources/views/site/default.blade.php   layout das páginas (substitui-o pelo design do cliente)
resources/views/blocks/              uma view por componente (app/Blocks/)
database/seeders/                    dados de demonstração
docker/setup.sh                      arranque num só comando
app/
├── Actions/SaveEntry.php            criar/atualizar registos + revisões
├── Fields/                          tipos de campo, validação, limpeza de HTML
├── Http/Controllers/Admin/          API do painel
resources/js/admin/                  painel Vue 3 (views/, components/, api.js, router.js)
├── Http/Controllers/Api/V1/         API pública
├── Http/Middleware/AuthenticateApiKey.php
├── Jobs/SendWebhook.php             entrega assinada de um evento
├── Webhooks/                        eventos e proteção dos URLs
├── Models/                          Site, ApiKey, ContentCollection, Field, Entry, EntryRevision, Media, User
└── Support/                         Role, EntryQuery (filtros), EntryPresenter (formato da resposta)
config/cms.php                       limites e definições do CMS
database/migrations/                 esquema
docker/ · docker-compose.yml
packages/cms-client/                 SDK em JavaScript
tests/Feature/                       testes da API pública, de administração e dos webhooks
```

## Próximos marcos

- [x] Painel de administração (Vue 3)
- [x] Verificação em dois passos (2FA) no login do painel
- [x] Imagens em vários tamanhos (cópias WebP e `srcset`)
- [ ] Disco S3
- [x] Registo de atividade
- [x] Cópias de segurança da base de dados (`cms:backup`)
- [x] Documentação OpenAPI da API pública (`docs/openapi.json` e `/docs/api`)
- [x] Imagem Docker de produção (`docker/production/Dockerfile`, guia em `NOVO-CLIENTE.md` §7.8)
- [x] SDK em JS e webhooks
- [ ] Publicar o SDK no npm
