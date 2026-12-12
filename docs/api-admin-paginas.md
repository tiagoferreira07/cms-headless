# API de administração: páginas, componentes e pré-visualização

Contrato entre o backend e o painel (editor de páginas). Todas as rotas `/api/admin/*` usam a sessão do painel ou um token Sanctum.
Papéis: `viewer` só lê; `editor` e `owner` alteram. Um utilizador que não é membro do site recebe 404.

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
