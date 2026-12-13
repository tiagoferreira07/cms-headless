# API de administração: páginas, componentes e pré-visualização

Contrato entre o backend e o painel (editor de páginas). Todas as rotas `/api/admin/*` usam a sessão do painel ou um token Sanctum.
Papéis: `viewer` só lê; `editor` e `owner` alteram. Um utilizador que não é membro do site recebe 404.

**Erros.** Todas as respostas 4xx (do painel, da API pública e do formulário do site) trazem `message` em português de Portugal (`APP_LOCALE=pt_PT`, traduções em `lang/pt_PT/`). Os 422 trazem também `errors.campo`, com os nomes dos campos do painel ("O campo título é obrigatório."). As mensagens que não são de validação estão em `App\Support\ErrorMessages` (por exemplo, 401 "A sessão terminou. Entre outra vez.", 404 "Não encontrámos o que procura.", 429 "Demasiados pedidos seguidos. Tente outra vez daqui a um minuto.", com `Retry-After`). O painel mostra-as tal como chegam.

**Formato das respostas.** Desde o passo 2.8 (S5), os modelos saem por API Resources em `app/Http/Resources`, cada um com a lista explícita dos seus campos; o formato documentado aqui não mudou. Uma coluna nova numa tabela só aparece na API depois de alguém a pôr no Resource. As datas continuam em ISO 8601 com microssegundos (`2026-12-13T12:00:00.000000Z`), as listas paginadas continuam no formato plano do Laravel (`current_page`, `data`, `last_page`, `total`…) e os campos JSON (`blocks`, `seo`, `data`, `settings`, `changes`…) saem como estão gravados. Ficaram de fora objetos que algumas respostas traziam por arrasto e que não estão neste documento: o `site` e a `collection` inteiros ao gravar páginas, registos, coleções, chaves e webhooks, o `pivot` na lista de sites de um membro e o `published_event_at` dos registos.

## Componentes

### `GET /api/admin/blocks`

```json
{ "data": [
  { "type": "cards", "name": "Cartões", "category": "Conteúdo", "icon": "cards",
    "description": "Lista de cartões…",
    "fields": [
      { "handle": "title", "label": "Título", "type": "text", "is_required": false, "options": { "max": 160 } },
      { "handle": "cards", "label": "Cartões", "type": "repeater", "is_required": false,
        "options": { "item_label": "Cartão", "max": 12, "fields": [
          { "handle": "title", "label": "Título", "type": "text", "is_required": true } ] } }
    ],
    "example": { "title": "Serviços", "cards": [ { "title": "Design" } ] } }
] }
```

- Os campos têm a mesma forma e os mesmos tipos que os campos das coleções.
- Tipos novos: `repeater` (lista de itens; `options.fields`, `options.min`, `options.max`, `options.item_label`; sub-campos não podem ser `blocks` nem `repeater`) e `link` (URL `http(s)://`, caminho `/contactos`, âncora `#topo`, `mailto:` ou `tel:`).
- `example` são dados para preencher um bloco acabado de adicionar.
- Componentes base: `hero`, `text`, `image-text`, `gallery`, `cards`, `testimonials`, `faq`, `cta`, `contact-form`, `collection-list`.
- Um componente novo é uma classe em `app/Blocks/` e uma view em `resources/views/blocks/`; aparece sozinho nesta lista.

## Blocos de uma página

`pages.blocks` é uma lista ordenada:

```json
[ { "id": "k3j9a0x2qd", "type": "hero", "data": { "title": "Olá", "image": "<uuid do ficheiro>" }, "hidden": false } ]
```

- `id`: texto curto (`[A-Za-z0-9_-]`, até 40). O editor pode gerá-lo; se faltar, o servidor gera um.
- `data`: só os campos do componente; chaves desconhecidas são removidas; texto rico é limpo (sem scripts).
- Campos `media` guardam o uuid do ficheiro (ou lista de uuids). Têm de ser ficheiros do mesmo site.
- `hidden: true` guarda o bloco mas não o mostra no site nem na pré-visualização.
- Erros 422 vêm com a posição: `blocks.2.data.title`, `blocks.3.data.cards.1.title`, `blocks.0.type`.

## Páginas

Base: `/api/admin/sites/{site}/pages`

| Método e rota | Papel | O que faz |
| --- | --- | --- |
| `GET /pages?status=` | viewer | Lista plana para montar a árvore |
| `GET /pages/{page}` | viewer | Página completa com `preview_url` |
| `POST /pages` | editor | Cria (201) |
| `PATCH /pages/{page}` | editor | Altera só o que vier no pedido |
| `DELETE /pages/{page}` | editor | Vai para o lixo (204); 422 se tiver sub-páginas |
| `POST /pages/{page}/duplicate` | editor | Cópia em rascunho, "Título (cópia)", caminho `…-copia` (201) |
| `POST /pages/reorder` | editor | Move páginas na árvore; devolve a lista |
| `GET /pages/{page}/revisions` | viewer | Revisões, mais recente primeiro (máx. 50) |
| `POST /pages/{page}/revisions/{revision}/restore` | editor | Repõe título, blocos e SEO (cria nova revisão) |

### Lista

```json
{ "data": [ { "id": "…", "parent_id": null, "title": "Serviços", "slug": "servicos", "path": "/servicos",
  "template": "default", "status": "published", "sort_order": 1,
  "published_at": "2026-12-12T10:00:00.000000Z", "updated_at": "…" } ] }
```

Ordem: `sort_order`, depois título. A árvore monta-se com `parent_id`.

### Página completa (GET, POST, PATCH, duplicate, restore)

Os campos da lista, mais `blocks`, `seo`, `created_by`, `updated_by`, `created_at`, `deleted_at`, e:

- `seo`: `{ "title": null, "description": null, "image": null, "noindex": false }` (`image` é um uuid de ficheiro)
- `preview_url`: link assinado para o iframe, válido 30 minutos e só para esta página
- `url`: endereço público quando a página está publicada e visível, senão `null`

### Corpo de POST / PATCH

```json
{ "title": "Web design", "slug": "web-design", "parent_id": "<uuid ou null>", "template": "default",
  "status": "draft|published|archived", "published_at": "2026-12-20T09:00:00Z", "sort_order": 3,
  "blocks": [ … ], "seo": { "title": "…", "description": "…", "image": null, "noindex": false } }
```

- Criar exige `title`. Sem `slug`, é gerado a partir do título.
- `path` é calculado: caminho da página-mãe + `/` + `slug`. Mudar o slug ou a mãe move também as sub-páginas.
- A página inicial é a página de topo com `slug` vazio (`path` `/`). Não pode ter sub-páginas.
- Recusados com 422 em `slug`: caminho já usado, e endereços reservados no topo (`admin`, `api`, `preview`, `up`, `storage`, `build`, `formularios`, `sitemap.xml`, `robots.txt`).
- `parent_id` não pode ser a própria página nem uma sub-página dela (422 em `parent_id`).
- Publicar sem data usa a data atual; uma data futura agenda (o `cms:publish-scheduled` envia o webhook na hora).
- Webhooks: `page.created`, `page.updated`, `page.published`, `page.unpublished`, `page.deleted`.

### Reordenar

```json
POST /pages/reorder
{ "items": [ { "id": "…", "parent_id": null, "sort_order": 0 }, { "id": "…", "parent_id": "…", "sort_order": 1 } ] }
```

Basta enviar as páginas que mudaram. 422 em `items` se criar um ciclo, se dois caminhos ficarem iguais ou se puser algo dentro da página inicial.

## Pré-visualização ao vivo

### `GET /preview/pagina/{page}?expires=…&signature=…`

É o `preview_url` da página. Desenha a página gravada com o layout e as views do site (`resources/views/site/default.blade.php`).
Sem login; o link assinado é a autorização. Link alterado, de outra página ou expirado: 403. Responde com `X-Robots-Tag: noindex`.

Dentro do HTML:

- um só elemento com `data-cms-blocks` envolve todos os blocos;
- cada bloco está num `<div data-block-id="{id}" data-block-type="{type}">`.

### `POST /api/admin/sites/{site}/preview/render` (editor)

```json
{ "page": { "title": "…", "blocks": [ … ], "seo": { … } } }
→ 200 { "html": "<div data-block-id=\"k3j9a0x2qd\" data-block-type=\"hero\">…</div>\n…" }
```

Só os blocos, sem layout, prontos para trocar o conteúdo de `[data-cms-blocks]` no iframe (mesma origem que `/admin`).
Nada é gravado. Blocos inválidos: 422 com as chaves de cima (`blocks.N.data.campo`).

## Menus

Base: `/api/admin/sites/{site}/menus`

| Método e rota | Papel | O que faz |
| --- | --- | --- |
| `GET /menus` | viewer | `{ "data": [ menu, … ] }`, cada menu com `items` |
| `GET /menus/{menu}` | viewer | Um menu com `items` |
| `POST /menus` | editor | Cria `{ "handle": "topo", "name": "Topo", "items": [ … ] }` (201) |
| `PUT /menus/{menu}` | editor | Altera `name`/`handle` e, se vier `items`, substitui a árvore inteira |
| `DELETE /menus/{menu}` | editor | Apaga o menu e os itens (204) |

```json
{ "id": 1, "handle": "topo", "name": "Topo", "items": [
  { "id": 10, "parent_id": null, "label": "Serviços", "type": "page", "page_id": "<uuid>", "entry_id": null, "url": null, "open_in_new_tab": false, "sort_order": 0 } ] }
```

- `items` é uma lista plana; a árvore monta-se com `parent_id`. Máximo 3 níveis.
- Ao gravar, itens com `id` conhecido são atualizados, itens com outro `id` (ex. `"new-1"`) são criados, e os que faltam são apagados. `parent_id` pode apontar para um `id` novo do mesmo pedido.
- `type`: `page` (exige `page_id`), `entry` (exige `entry_id`) ou `url` (exige `url`, com as regras do tipo `link`). 422 com `items.N.campo`.
- `handle` é único no site (`^[a-z][a-z0-9_-]*$`).

## Definições do site

`GET /api/admin/sites/{site}/settings` (viewer) e `PATCH` (owner):

```json
{ "groups": [ { "handle": "identity", "label": "Identidade", "description": "…",
    "fields": [ { "handle": "color_primary", "label": "Cor principal", "type": "color", "is_required": false, "options": {} } ] } ],
  "values": { "logo": null, "color_primary": "#1a2b3c", "email": "ola@exemplo.pt" } }
```

- `PATCH { "values": { "color_primary": "#1A2B3C" } }` altera só o que vier; o resto mantém-se. Devolve o mesmo formato.
- Tipo novo `color`: `#rrggbb` (guardado em minúsculas). Erros 422 em `values.campo`.
- Grupos: `identity`, `contacts`, `social`, `seo`. Declarados em `app/Settings/SiteSettings.php`.
- No site (`resources/views/site/default.blade.php`): `color_primary` e `color_accent` passam a variáveis CSS do design (`--color-ink` e `--color-accent`, em `SiteContent::THEME_COLORS`), só quando são `#rrggbb`; `opening_hours` e `map_url` aparecem no rodapé; `seo_image` é a imagem de partilha (`og:image`) das páginas que não têm `seo.image`.

## Ficheiros em uso e caixote

### `GET /api/admin/sites/{site}/media/{media}/usage` (viewer)

```json
{ "data": [
  { "type": "page", "id": "<uuid da página>", "label": "Sobre nós" },
  { "type": "entry", "id": "<uuid do registo>", "collection_id": "<uuid da coleção>", "label": "Casa no Gerês" },
  { "type": "settings", "id": "logo", "label": "Logótipo" } ] }
```

- Páginas: campos `media` dos blocos (também dentro de repetidores e em blocos escondidos) e `seo.image`. Ordenadas pelo título.
- Registos: campos `media`, sub-campos `media` de repetidores e qualquer valor dentro de campos `blocks`. `label` é o campo de `settings.slug_from` da coleção, ou o primeiro campo de texto preenchido, ou o slug.
- Definições: `id` é o nome do campo (`logo`, `favicon`, `seo_image`) e `label` a sua etiqueta.
- Páginas e registos no lixo não contam. `data` vazio: o ficheiro não está a ser usado.

### `DELETE /api/admin/sites/{site}/media/{media}[?force=1]` (editor)

- Em uso e sem `force=1`: `409 { "message": "Este ficheiro está a ser usado. Se o apagar, deixa de aparecer nesses sítios.", "usage": [ … ] }` (o mesmo formato de cima). Nada é apagado.
- Sem uso, ou com `force=1`: vai para o caixote (204). Deixa de aparecer na biblioteca, no site e na API; o ficheiro fica no disco.
- O comando `cms:media-purge` (agendado todos os dias à meia-noite) apaga do disco e da base de dados os ficheiros que estão no caixote há mais de 30 dias (`--days=N` para outro prazo).
- Um ficheiro apagado com `force=1` que ainda está escrito numa página, num registo ou nas Definições sai do disco ao fim dos 30 dias, mas a sua linha fica no caixote enquanto esse conteúdo o nomear.
- Ao gravar uma página, um registo, as Definições ou um menu, as referências a ficheiros, registos e páginas que estão no caixote são retiradas antes da validação (um valor único passa a `null`, uma lista perde o id, um item de menu sai e os seus filhos sobem um nível). Assim o conteúdo volta a gravar-se depois de "Apagar mesmo assim". Um id de outro site, ou que nunca existiu, continua a dar 422.

## Mensagens do formulário de contacto

### No site: `POST /formularios/contacto`

É para onde envia o componente "Formulário de contacto" (`contact-form`). Rota web, com CSRF; funciona sem JavaScript.

| Campo | Regras |
| --- | --- |
| `name` | obrigatório, até 200 caracteres |
| `email` | obrigatório, email, até 255 |
| `message` | obrigatório, até 5000 |
| `website` | isco: fica escondido e as pessoas deixam-no vazio. Se vier preenchido, a resposta é a de um envio certo, mas nada é gravado nem enviado |

- Grava em `form_submissions`: `form` = `contacto`, `data` = `{ name, email, message }` e `ip_hash` (HMAC-SHA256 do IP com a `APP_KEY`; o IP nunca é guardado).
- Avisa por email o endereço `email` das Definições (Contactos), se existir, numa notificação em fila (precisa do worker). "Responder" no email responde a quem escreveu.
- Limite: 5 envios por minuto por IP.
- Pedido normal: volta à página de onde veio, no formulário (`#contacto`). Correu bem: o componente mostra a sua "Mensagem de sucesso" (`success_message`) em vez do formulário. Erros: aparecem por baixo de cada campo, com o que a pessoa escreveu (saco de erros `contacto`). Demasiados envios, ou a página aberta tanto tempo que a sessão expirou: uma mensagem por cima do formulário.
- Pedido JSON (`Accept: application/json`): `201 { "message": "Obrigado! A sua mensagem foi enviada." }`, `422` com os erros, ou `429 { message }`.
- Na pré-visualização do editor o botão fica desligado e o formulário não mostra mensagens.

### No painel

Base: `/api/admin/sites/{site}/submissions`

| Método e rota | Papel | O que faz |
| --- | --- | --- |
| `GET /submissions?status=unread\|all&page=N` | viewer | Lista paginada (25 por página), mais recentes primeiro. `status` por omissão: `all` |
| `PATCH /submissions/{submission}` | editor | `{ "read": true }` ou `{ "read": false }`; devolve a mensagem |
| `DELETE /submissions/{submission}` | editor | Apaga de vez (204) |

```json
{ "data": [ { "id": 12, "form": "contacto",
    "data": { "name": "Ana Silva", "email": "ana@exemplo.pt", "message": "Olá! Queria um orçamento." },
    "read_at": null, "created_at": "2026-12-13T10:00:00.000000Z" } ],
  "current_page": 1, "last_page": 1, "per_page": 25, "total": 1, "unread_count": 1, … }
```

- `unread_count` conta todas as mensagens por ler do site, seja qual for o filtro (para o número ao lado de "Mensagens").
- Marcar outra vez como lida mantém a hora em que foi lida pela primeira vez.

## A minha conta e recuperar a palavra-passe

### `PATCH /api/admin/me` (qualquer utilizador com sessão)

```json
{ "name": "Ana Silva", "email": "ana@exemplo.pt", "current_password": "…", "password": "…", "password_confirmation": "…" }
→ 200 { "user": { "id": 1, "name": "Ana Silva", "email": "ana@exemplo.pt", "is_super_admin": false, "sites": [ … ] } }
```

- Todos os campos são opcionais; muda só o que vier. Devolve `{ user }` no formato de `GET /me`.
- `current_password` é obrigatório para mudar o email (um email diferente do atual) ou a palavra-passe. Errado: 422 em `current_password`.
- Palavra-passe nova: 12 ou mais caracteres, com letras e números, e `password_confirmation` igual. Erros 422 em `password`.
- Email já usado por outra conta: 422 em `email`.
- Uma palavra-passe nova termina as outras sessões (as do painel e os tokens). A sessão que a mudou continua aberta; um pedido com token mantém esse token.
- Histórico: `user.updated` com `{ "fields": ["name", "email"] }` e `user.password_changed`, nunca os valores.

### `POST /api/admin/forgot-password` (sem sessão)

```json
{ "email": "ana@exemplo.pt" } → 200 { "message": "Se este email tiver uma conta, vai receber um link para escolher uma palavra-passe nova." }
```

- A resposta é sempre a mesma, exista ou não uma conta com esse email. O email sai pela fila (precisa do worker); no máximo um link por conta a cada minuto.
- O link é `{APP_URL}/admin/redefinir-palavra-passe?token=…&email=…` (ecrã do painel, sem sessão), feito sempre com o `APP_URL`, nunca com o endereço do pedido. É válido durante 60 minutos e só uma vez.
- Limite: 5 pedidos por minuto por email e IP, como o login (contados à parte do login). Depois, 429.

### `POST /api/admin/reset-password` (sem sessão)

```json
{ "token": "…", "email": "ana@exemplo.pt", "password": "…", "password_confirmation": "…" }
→ 200 { "message": "A palavra-passe foi mudada. Já pode entrar com a nova." }
```

- Token errado, já usado, expirado ou de outro email: 422 em `email` ("Este link para redefinir a palavra-passe já não é válido. Peça um novo.").
- Palavra-passe com as regras de cima: 422 em `password`.
- Termina todas as sessões e apaga todos os tokens da conta. Histórico: `auth.password_reset`.
- O mesmo limite de 5 por minuto.

## Histórico de atividade

`GET /api/admin/sites/{site}/activity?subject_type=page&subject_id=<id>&user_id=&per_page=25` (viewer), paginado, mais recente primeiro:

```json
{ "data": [ { "id": 7, "action": "page.published", "subject_type": "page", "subject_id": "<uuid>",
  "subject_label": "Sobre nós", "changes": { "fields": ["status", "published_at"] },
  "user": { "id": 1, "name": "Ana" }, "created_at": "…" } ], "current_page": 1, "last_page": 1, … }
```

As linhas com `subject_type: "entry"` trazem também `collection_id` (o registo pode estar no caixote), ou `null` se o registo já não existir; o painel liga a `/admin/s/{site}/content/{collection_id}/{entry_id}`. As outras linhas não trazem a chave. Tudo carregado numa só consulta.

Ações: `page.created|updated|published|unpublished|deleted`, `entry.*` (as mesmas), `media.uploaded|deleted`, `menu.created|updated|deleted`, `settings.updated`, `collection.saved|deleted`.

Eventos de segurança, que só aparecem a quem gere o site (owner ou super admin):

| Ação | `subject_type` | `user` | `changes` |
| --- | --- | --- | --- |
| `auth.login` | `user` (quem entrou) | quem entrou | `{ "via": "session" }` ou `{ "via": "token" }` |
| `auth.failed` | nenhum | nenhum | `{ "email": "…" }` (o email tentado) |
| `user.created` | `user` | o super admin | `{ "is_super_admin": false }` |
| `user.updated` | `user` | o super admin, ou o próprio em "A minha conta" | `{ "fields": ["name", "password"] }` (só os nomes) |
| `user.password_changed` | `user` | o próprio (em "A minha conta") | `{}` |
| `auth.password_reset` | `user` | o próprio (pelo link do email) | `{}` |
| `user.deleted` | `user` | o super admin | `{}` |
| `member.added` | `user` (o membro) | quem o juntou | `{ "role": "editor" }` |
| `member.role_changed` | `user` | quem mudou | `{ "from": "editor", "to": "viewer" }` |
| `member.removed` | `user` | quem retirou | `{ "role": "viewer" }` |
| `api_key.created` | `api_key` | quem criou | `{ "abilities": ["read"] }` |
| `api_key.revoked` | `api_key` | quem revogou | `{}` |
| `webhook.created`, `webhook.deleted`, `webhook.secret_rotated` | `webhook` | quem fez | `{}` |
| `webhook.updated` | `webhook` | quem mudou | `{ "fields": ["name"] }` |

Nunca entram palavras-passe, chaves, segredos nem o URL de um webhook (pode levar um token). Os eventos de entrada e de contas ficam no site da instalação. As mensagens do formulário de contacto não entram no histórico.

As tentativas de entrada falhadas (`auth.failed`) guardam o email tentado, por isso o comando `cms:activity-purge` (agendado todos os dias à meia-noite) apaga as que têm mais de 90 dias (`--days=N` para outro prazo). O resto do histórico fica.

Início de sessão, "esqueci-me da palavra-passe" e "redefinir": no máximo 5 pedidos por minuto para o mesmo email e IP, e 20 por minuto para o mesmo IP com qualquer email (`config/cms.php`, `admin`). Depois, 429 com `Retry-After`.

## Chaves de API e webhooks

- `POST /api/admin/sites/{site}/api-keys` (owner): `abilities` tem de incluir `read` (`["read"]` ou `["read", "preview"]`; sem `abilities` fica `["read"]`). Sem `read`: 422 em `abilities` ("Uma chave precisa da permissão de leitura.").
- `GET /api/admin/sites/{site}/webhooks` (owner):

```json
{ "data": [ { "id": 1, "name": "Rebuild", "url": "https://…", "events": ["*"], "is_active": true, …,
    "last_delivery": { "ok": false, "status_code": 500, "error": null, "created_at": "…" } } ],
  "meta": { "queued_deliveries": 0 } }
```

`last_delivery` é a tentativa mais recente (`null` se ainda não houve nenhuma; `ok` é uma resposta 2xx). `queued_deliveries` conta as entregas na fila `database` que podiam ter corrido há mais de 2 minutos e ainda esperam (as novas tentativas à espera do seu intervalo não contam): sinal de que o worker da fila não está a correr. É 0 com outra fila.

## Site público e API pública

O site em Blade mostra cada página publicada no seu caminho (`GET /servicos/web`), com o layout `resources/views/site/<template>.blade.php`, os menus `topo` e `rodape` e as definições do site. Rascunhos, páginas agendadas e caminhos desconhecidos dão 404. Enquanto não houver página inicial publicada, `/` mostra só o aviso "Este site ainda não tem página inicial." (estado 200, `noindex`).

Para os motores de busca:

- `GET /sitemap.xml`: as páginas publicadas que não têm `seo.noindex`, com `loc` (o endereço completo) e `lastmod` (a última gravação ou, se for mais recente, a hora em que a página ficou visível).
- `GET /robots.txt`: com `APP_ENV=production`, deixa indexar (menos `/admin/`, `/api/` e `/preview/`) e aponta para o sitemap. Noutro ambiente responde `Disallow: /`, para que uma demonstração posta online não apareça no Google. Não há `public/robots.txt`: se houvesse, o servidor web servia-o em vez desta rota.

Para front-ends separados, com a chave API (`Authorization: Bearer …`):

| Rota | Devolve |
| --- | --- |
| `GET /api/v1/pages` | `{ data: [ { id, parent_id, title, path, published_at, updated_at } ] }` das páginas publicadas |
| `GET /api/v1/pages?path=/servicos/web` | `{ data: { id, parent_id, title, path, template, seo, blocks, published_at, updated_at } }`; 404 se não houver |
| `GET /api/v1/menus/{handle}` | `{ data: { handle, name, items: [ { id, label, type, url, open_in_new_tab, page, entry, children } ] } }` |
| `GET /api/v1/settings` | `{ data: { logo, color_primary, email, … } }` |

- Nos blocos e no SEO, os ficheiros vêm como objetos `{ id, url, alt, width, height, … }`; blocos escondidos não aparecem.
- Itens de menu que apontam para páginas ou registos não publicados (ou no lixo) não aparecem, nem os seus sub-itens. Itens do tipo `entry` têm `url: null` e trazem `entry: { collection, slug }` para o front-end montar o link.
- `?preview=1` com uma chave que tenha a permissão `preview` mostra também rascunhos (sem cache).
- SDK: `cms.pages()`, `cms.page(path)`, `cms.menu(handle)`, `cms.settings()`.
