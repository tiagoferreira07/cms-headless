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
- Campos `media`: `options.accept` diz que ficheiros se podem escolher, e o servidor confirma-o ao gravar (também dentro de repetidores, nas coleções e nas Definições): `image` (só imagens; senão 422 "Escolha uma imagem."), `video` (só vídeos MP4 ou WebM, `video/mp4` e `video/webm`; senão 422 "Escolha um vídeo MP4 ou WebM.") ou `any` (qualquer ficheiro, como sem `accept`). O seletor do painel pede à biblioteca só esse tipo (`?type=image` ou `?type=video`).
- `options.show_if` (só nos componentes, definidos no código): `{ "kind": "vídeo" }` ou `{ "kind": ["a", "b"] }`. O painel só mostra o campo enquanto o campo vizinho com esse `handle` tiver um desses valores; o valor que já tenha fica guardado. É só uma ajuda de apresentação: o servidor não o usa ao validar. Hoje: o vídeo de um slide do Slideshow só aparece quando o tipo é "vídeo".
- `example` são dados para preencher um bloco acabado de adicionar.
- Componentes base: `slideshow`, `hero`, `text`, `image-text`, `gallery`, `cards`, `testimonials`, `faq`, `cta`, `contact-form`, `collection-list`.
- `slideshow` (Slideshow): `slides` (obrigatório, 1 a 6), cada um com `kind` (`fotografia` ou `vídeo`), `image` (a fotografia, ou a capa do vídeo enquanto carrega e para quem prefere menos movimento; só imagens), `image_mobile` (opcional, só imagens), `video` (MP4 ou WebM), `eyebrow`, `title` (obrigatório), `text`, dois botões (`button_label` e `button_url`, `button2_label` e `button2_url`) e `align` (`esquerda` ou `centro`). No bloco: `height` (`ecrã inteiro`, `grande` ou `média`; os valores em minúsculas, como nos outros componentes), `autoplay`, `interval` (3 a 15 segundos) e `overlay` (0 a 80 %). Um slide `vídeo` sem vídeo não é recusado: o site mostra a imagem.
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
| `DELETE /pages/{page}` | editor | Vai para o [caixote](#caixote) (204); 422 se tiver sub-páginas fora do caixote |
| `POST /pages/{page}/duplicate` | editor | Cópia em rascunho, "Título (cópia)", caminho `…-copia` (201) |
| `POST /pages/{page}/home` | editor | "Tornar página inicial": a página passa para `/`, no primeiro nível, e a antiga página inicial fica com um endereço feito a partir do título (o primeiro livre, `-2`…). 422 (`page`) se tiver sub-páginas. Devolve a página |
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
- `draft`: as alterações por publicar de uma página visível (`{ title, template, blocks, seo, saved_at, saved_by }`), ou `null`. O editor abre-as em vez dos campos publicados; a pré-visualização assinada (`preview_url`) também as mostra. Na lista, cada página traz `has_draft`.

### Corpo de POST / PATCH

```json
{ "title": "Web design", "slug": "web-design", "parent_id": "<uuid ou null>", "template": "default",
  "status": "draft|published|archived", "published_at": "2026-12-20T09:00:00Z", "sort_order": 3,
  "blocks": [ … ], "seo": { "title": "…", "description": "…", "image": null, "noindex": false } }
```

- Criar exige `title`. Sem `slug`, é gerado a partir do título.
- `path` é calculado: caminho da página-mãe + `/` + `slug`. Mudar o slug ou a mãe move também as sub-páginas.
- A página inicial é a página de topo com `slug` vazio (`path` `/`). Não pode ter sub-páginas.
- Recusados com 422 em `slug`: caminho já usado (as páginas no caixote não contam); o slug vazio numa página com subpáginas fora do caixote, porque uma página com subpáginas não pode passar a página inicial ("Uma página com subpáginas não pode ser a página inicial. Mude primeiro as subpáginas de sítio."); e endereços reservados no topo (`admin`, `api`, `preview`, `up`, `storage`, `build`, `formularios`, `sitemap.xml`, `robots.txt`).
- `parent_id` não pode ser a própria página nem uma sub-página dela (422 em `parent_id`).
- Publicar sem data usa a data atual; uma data futura agenda (o `cms:publish-scheduled` envia o webhook na hora).
- **Página visível ("Gravar" e "Publicar alterações").** Um PATCH sem `status` nem `published_at` a uma página publicada e visível não muda o site: `title`, `template`, `blocks` e `seo` vão para o `draft` (juntos ao que já lá estava), e o site, a API pública e o sitemap continuam com a versão publicada. O `slug`, a `parent_id` e o `sort_order` aplicam-se logo, como antes. Um rascunho que volta a ficar igual ao publicado desaparece (`draft: null`).
- Um PATCH com `status` (publicar, despublicar, arquivar) ou `published_at` (agendar) passa o rascunho, com o que o pedido trouxer por cima, para a página, e o `draft` fica `null`. "Publicar alterações" no editor manda `{ …, "status": "published" }`.
- `DELETE /api/admin/sites/{site}/pages/{page}/draft` (editor): "Descartar alterações", esquece o rascunho e devolve a página publicada. Histórico: `page.draft_discarded`. Guarda uma versão com o conteúdo publicado, que fica no topo de "Versões".
- Gravar só o rascunho e "Descartar" não mudam o `updated_at` nem o `updated_by` (o rascunho tem `saved_at` e `saved_by`): o `<lastmod>` do sitemap e o `updated_at` da API pública só mudam quando o site muda.
- **Duas pessoas na mesma página.** Cada página traz `edit_version`, um número que sobe a cada alteração. O editor manda-o em cada "Gravar", "Publicar" e mudança de estado (despublicar, arquivar); se entretanto outra pessoa gravou a página, a resposta é **409** ("Outra pessoa gravou esta página…") e nada é escrito. As alterações de quem recebeu o 409 ficam no navegador e voltam a aparecer depois de recarregar. Um pedido sem `edit_version` (outros clientes da API) grava como antes: vale o último. O mesmo vale para "Descartar alterações" (`DELETE …/draft?edit_version=7`) e para repor uma versão (`edit_version` no corpo do `POST …/restore`).
- Um texto vazio (`""`) nos campos dos blocos, dos registos e das Definições é guardado como `null`, como a API já faz com os pedidos; uma página gravada por um seeder com `""` não deixa um rascunho sem diferenças.
- Repor uma versão (`…/revisions/{revision}/restore`) numa página visível também vai para o rascunho. Cada gravação guarda uma versão: as do rascunho ficam com `status: "draft"`.
- Duplicar copia o que o editor mostra (o rascunho, se houver).
- Webhooks: `page.created`, `page.updated`, `page.published`, `page.unpublished`, `page.deleted`. Uma gravação que só muda o rascunho de uma página visível não envia nenhum (o site não mudou); "Publicar alterações" envia `page.updated`.
- Histórico: `page.draft_saved` (com `{ "fields": [...] }`, os campos que mudaram no rascunho) e, ao publicar um rascunho, `page.published`.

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

`GET /api/admin/sites/{site}/settings` e `PATCH`, só para quem gere o site (owner; os outros papéis recebem 403):

```json
{ "groups": [ { "handle": "identity", "label": "Identidade", "description": "…", "screen": "settings",
    "fields": [ { "handle": "color_primary", "label": "Cor principal", "type": "color", "is_required": false, "options": {} } ] } ],
  "values": { "logo": null, "color_primary": "#1a2b3c", "email": "ola@exemplo.pt" } }
```

- `PATCH { "values": { "color_primary": "#1A2B3C" } }` altera só o que vier; o resto mantém-se. Devolve o mesmo formato.
- Tipo novo `color`: `#rrggbb` (guardado em minúsculas). Erros 422 em `values.campo`.
- Grupos: `identity`, `contacts`, `social`, `seo`, `header` e `footer`. Declarados em `app/Settings/SiteSettings.php`.
- `screen` diz em que ecrã do painel aparece cada grupo: `settings` (Definições) ou `appearance` (Aparência: `header` e `footer`). Os dois ecrãs usam este mesmo `GET` e `PATCH`.
- Aparência, cabeçalho: `header_layout` (`classico`, `centrado`, `flutuante` ou `ecra-inteiro`), `header_sticky`, `header_transparent`, `header_button` com `header_button_label` e `header_button_url`, a barra de aviso (`announcement`, `announcement_text`, `announcement_link_label`, `announcement_url`) e `logo_light` (só imagens). Rodapé: `footer_layout` (`simples`, `colunas` ou `grande`), `footer_dark`, `footer_show_menu`, `footer_show_contacts`, `footer_show_hours`, `footer_show_social`, `footer_show_back_to_top` e a chamada para contacto do rodapé grande (`footer_cta_title`, `footer_cta_text`, `footer_cta_button_label`, `footer_cta_button_url`).
- O layout do site não lê estes valores diretamente: recebe `$appearance` de `App\Support\Appearance::from()`, com um valor por omissão para o que nunca foi gravado (cabeçalho `classico`, fixo e transparente; rodapé `colunas`, claro, com tudo à vista) e sem botões, links ou chamadas incompletos (um botão sem texto ou sem link fica `null`).

### `POST /api/admin/sites/{site}/appearance/preview` (owner)

A pré-visualização do ecrã Aparência: a página inicial do site desenhada com os valores que estão a ser editados, antes de os gravar.

```json
{ "values": { "header_layout": "centrado", "footer_layout": "grande", "footer_cta_title": "Tem um projeto em mente?" } }
→ 200 { "html": "<!DOCTYPE html>\n<html lang=\"pt-PT\">…</html>" }
```

- `values` valida-se exatamente como no `PATCH` das definições: erros 422 em `values.campo`. Aceita qualquer definição, não só as da Aparência.
- Os valores juntam-se às definições gravadas numa cópia do site em memória. Nada é gravado, nem guardado em cache (`Cache-Control: no-store`), nem entra no histórico.
- `html` é o documento inteiro: a página inicial (`/`, publicada ou em rascunho) com o layout dela (`site.{template}`), como a pré-visualização de uma página (`noindex`, formulário de contacto desligado). O painel põe-no num `<iframe srcdoc>`.
- Sem página inicial: `422 { "message": "O site ainda não tem página inicial." }`.
- Editores e leitores: 403. Quem não é membro do site: 404.
- No site (`resources/views/site/default.blade.php`): `color_primary` e `color_accent` passam a variáveis CSS do design (`--color-ink` e `--color-accent`, em `SiteContent::THEME_COLORS`), só quando são `#rrggbb`; `opening_hours` e `map_url` aparecem no rodapé; `seo_image` é a imagem de partilha (`og:image`) das páginas que não têm `seo.image`.

## Ficheiros em uso e caixote

### `GET /api/admin/sites/{site}/media?type=&q=&ids=` (viewer)

A biblioteca, paginada (40 por página), mais recentes primeiro. Cada ficheiro: `{ id, url, filename, mime_type, size, width, height, alt, variants, created_at }`. `variants` lista as cópias WebP mais pequenas de uma imagem, da mais estreita à mais larga (`[{ url, width, height }]`); vazio nos outros ficheiros e nas imagens estreitas. O painel usa a primeira nas miniaturas.

- `type`: `image` (imagens), `video` (só MP4 e WebM, os vídeos que um campo `accept: video` aceita) ou `other` (tudo o que não é imagem, também os vídeos). Outro valor: 422 em `type`.
- `q` procura no nome do ficheiro; `ids` (uuids separados por vírgulas) devolve só esses.
- Carregar (`POST`, campo `file`, editor): JPG, PNG, GIF, WebP, AVIF, PDF, MP4 e WebM, até `CMS_MEDIA_MAX_KB` (20480, 20 MB, por omissão). O PHP tem de aceitar o mesmo tamanho (`upload_max_filesize` e `post_max_size`; ver o `.env.example`): um pedido maior do que o `post_max_size` dá 413.
- Um JPEG, PNG ou WebP ganha logo as cópias em WebP de `cms.media.image_widths` (480, 960, 1600 e 2400 px) que forem mais estreitas que ele (`App\Support\ImageVariants`), ao lado do original (`foto.jpg` → `foto-960.webp`). Uma fotografia tirada de lado (orientação EXIF) fica direita, e `width`/`height` passam a ser os da imagem direita. Se as cópias falharem (sem GD, um JPEG num PHP sem a extensão `exif`, uma imagem com mais de 60 milhões de píxeis ou grande demais para o `memory_limit`, ou o disco a recusar uma cópia), o envio conta na mesma, o ficheiro fica com as cópias que tinha e o site mostra o original até se correr `php artisan cms:media-variants`. "Apagar de vez" apaga também as cópias.

### `GET /api/admin/sites/{site}/media/{media}/usage` (viewer)

```json
{ "data": [
  { "type": "page", "id": "<uuid da página>", "label": "Sobre nós" },
  { "type": "entry", "id": "<uuid do registo>", "collection_id": "<uuid da coleção>", "label": "Casa no Gerês" },
  { "type": "settings", "id": "logo", "label": "Logótipo" } ] }
```

- Páginas: campos `media` dos blocos (também dentro de repetidores e em blocos escondidos) e `seo.image`. Ordenadas pelo título.
- Registos: campos `media`, sub-campos `media` de repetidores e qualquer valor dentro de campos `blocks`. `label` é o campo de `settings.slug_from` da coleção, ou o primeiro campo de texto preenchido, ou o slug.
- Definições: `id` é o nome do campo (`logo`, `favicon`, `seo_image`, `logo_light`) e `label` a sua etiqueta.
- Páginas e registos no lixo não contam. `data` vazio: o ficheiro não está a ser usado.

### `DELETE /api/admin/sites/{site}/media/{media}` (editor), com `?force=1` e `?purge=1` opcionais e independentes (`purge=1`: quem gere)

- Em uso e sem `force=1`: `409 { "message": "Este ficheiro está a ser usado. Se o apagar, deixa de aparecer nesses sítios.", "usage": [ … ] }` (o mesmo formato de cima). Nada é apagado.
- Sem uso, ou com `force=1`: vai para o caixote (204). Deixa de aparecer na biblioteca, no site e na API; o ficheiro fica no disco.
- O comando `cms:media-purge` (agendado todos os dias à meia-noite) apaga do disco e da base de dados os ficheiros que estão no caixote há mais de 30 dias (`--days=N` para outro prazo).
- "Apagar já" (`purge=1`, só o owner ou o super admin; editores recebem 403): o ficheiro não passa pelo caixote e sai do disco logo, com as cópias mais pequenas, como em [Apagar de vez](#apagar-de-vez). Serve para dados pessoais. O `force=1` continua a ser preciso num ficheiro em uso (o 409 é o mesmo). O webhook é `media.deleted`, como no "Apagar"; o histórico regista só `media.purged`.
- Um ficheiro apagado com `force=1` que ainda está escrito numa página, num registo ou nas Definições sai do disco ao fim dos 30 dias (ou com "Apagar de vez" no [caixote](#caixote)), mas a sua linha fica na base de dados, fora do caixote, enquanto esse conteúdo o nomear.
- Ao gravar uma página, um registo, as Definições ou um menu, as referências a ficheiros, registos e páginas que estão no caixote são retiradas antes da validação (um valor único passa a `null`, uma lista perde o id, um item de menu sai e os seus filhos sobem um nível). Assim o conteúdo volta a gravar-se depois de "Apagar mesmo assim". Um id de outro site, ou que nunca existiu, continua a dar 422.

## Caixote

Páginas, registos e ficheiros apagados no painel (o `DELETE` de cada um) vão para o caixote: saem do site, da API pública e das listas do painel, mas podem ser repostos. Base: `/api/admin/sites/{site}/trash`.

| Método e rota | Papel | O que faz |
| --- | --- | --- |
| `GET /trash?type=page\|entry\|media` | editor | O que está no caixote, mais recente primeiro (até 200 linhas). Sem `type`, os três tipos juntos |
| `POST /trash/{type}/{id}/restore` | editor | Repõe (200) |
| `DELETE /trash/{type}/{id}` | owner | Apaga de vez (204). Não se pode desfazer |

- `{type}` é `page`, `entry` ou `media`; `{id}` é o uuid.
- Leitores: 403 ("O seu papel neste site não permite fazer isto."), também os editores em "Apagar de vez". Quem não é membro do site: 404.
- Um `id` que não está no caixote deste site (de outro site, fora do caixote ou que não existe): 404 ("Não encontrámos o que procura."). Um `type` desconhecido na lista: 422 em `type`.
- Páginas e registos ficam no caixote até alguém os repor ou apagar de vez. Só os ficheiros saem sozinhos, ao fim de 30 dias (`cms:media-purge`).

### Lista

```json
{ "data": [
  { "type": "page", "id": "<uuid>", "label": "Web", "deleted_at": "2026-12-13T10:00:00.000000Z",
    "path": "/servicos/web", "status": "published",
    "parent": { "id": "<uuid>", "title": "Serviços", "in_trash": true } },
  { "type": "entry", "id": "<uuid>", "label": "Casa no Gerês", "deleted_at": "…",
    "slug": "casa-no-geres", "status": "draft", "collection": { "id": "<uuid>", "name": "Projetos" } },
  { "type": "media", "id": "<uuid>", "label": "equipa.jpg", "deleted_at": "2026-12-13T09:00:00.000000Z",
    "url": "https://…/storage/sites/…/equipa.jpg", "mime_type": "image/jpeg", "size": 48213,
    "purge_at": "2027-01-12T09:00:00.000000Z" } ],
  "meta": { "total": 3, "counts": { "page": 1, "entry": 1, "media": 1 }, "media_trash_days": 30 } }
```

- `label`: o título da página, o nome do registo (como em "Onde é usado": o campo de `settings.slug_from`, o primeiro campo de texto preenchido ou o slug) ou o nome do ficheiro.
- Páginas: `path` é o endereço que tinha. `parent` é a página-mãe (`null` numa página de topo), com `in_trash: true` quando também está no caixote: nesse caso a página só se repõe depois dela.
- Registos: `collection` diz onde abrir o registo depois de reposto (`/admin/s/{site}/content/{collection.id}/{id}`).
- Ficheiros: `url` serve para a miniatura (o ficheiro continua no disco enquanto está no caixote). `purge_at` é a partir de quando o `cms:media-purge` (todos os dias à meia-noite) o apaga de vez: 30 dias depois de apagado.
- `meta.total` conta as linhas do filtro pedido, também as que passam das 200. `meta.counts` conta cada tipo, seja qual for o filtro (para os separadores). `meta.media_trash_days` é o prazo dos ficheiros no caixote (`cms.media.trash_days`).

### Repor

```json
POST /trash/page/<uuid>/restore
→ 200 { "message": "Página reposta com o endereço /sobre-2, porque /sobre já está ocupado.",
        "address": { "from": "/sobre", "to": "/sobre-2" },
        "data": { "type": "page", "id": "<uuid>", "label": "Sobre", "deleted_at": null, "path": "/sobre-2", … } }
```

- O caixote não guarda endereços: enquanto uma página ou um registo lá está, outra página pode usar o mesmo caminho, e outro registo da coleção o mesmo slug. Ao repor, se o endereço estiver ocupado, fica com o primeiro livre (`-2`, `-3`…; a página inicial passa a `/inicio`). `address` diz o antigo e o novo; sem mudança, é `null`. `data` é a linha da lista, já fora do caixote.
- Uma página volta para debaixo da sua mãe, com o caminho que a mãe tem agora (se a mãe mudou de endereço, a página muda também). Se a mãe foi apagada de vez ou passou a ser a página inicial, volta ao topo.
- A página ou o registo volta com o estado que tinha: se estava publicado, volta ao site, à API pública e aos menus que tinham uma ligação para ele.
- `message`: "Página reposta.", "Página reposta com o endereço /x-2, porque /x já está ocupado.", "Página reposta com o endereço /admin-2, porque /admin está reservado pelo CMS.", "Página reposta com o endereço /novo/x." (a mãe mudou de endereço, foi apagada de vez ou passou a ser a página inicial), "Registo reposto.", "Registo reposto com o endereço casa-2, porque casa já está ocupado." e "Ficheiro reposto.".
- Recusado com 409 `{ "message": "…" }`, sem mudar nada:
  - subpágina com a mãe no caixote: "A página-mãe «Serviços» também está no caixote. Reponha-a primeiro.";
  - registo de uma coleção de registo único que já tem outro: "«Contactos» só pode ter um registo e já tem outro. Apague esse registo antes de repor este.";
  - registo com um campo "Valor único na coleção" que outro registo já usa (os registos no caixote não contam para os valores únicos): "O valor de «Email» deste registo já está a ser usado noutro registo. Mude-o nesse registo antes de repor este." Com mais de um campo: "Os valores de «Email» e «NIF» deste registo já estão a ser usados noutros registos. Mude-os nesses registos antes de repor este."
- Histórico: `page.restored`, `entry.restored` ou `media.restored`, com `changes: { "address": { "from": "…", "to": "…" } }` quando o endereço mudou.
- Webhooks: como uma gravação que traz a página ou o registo de volta, `page.updated` ou `entry.updated`, e depois `page.published` ou `entry.published` se ficar visível. Um ficheiro envia `media.uploaded`.

### Apagar de vez

- Página: sai com as versões. As ligações nos menus que apontavam para ela saem, e os seus subitens sobem para o lugar delas. Subpáginas que estejam no caixote ficam lá, sem mãe: ao repor, voltam ao topo. (Uma página com subpáginas fora do caixote não se apaga, por isso nenhuma página do site fica sem mãe.)
- Registo: sai com as versões e com as ligações nos menus. Os registos (também os do caixote) e os blocos de páginas que o escolhiam num campo de relação deixam de o ter (um valor único passa a `null`, uma lista perde o id), sem versão nova: já não o mostravam e continuam a gravar-se.
- Ficheiro: sai do disco logo, como o `cms:media-purge` faria ao fim dos 30 dias. Se uma página, um registo (também no caixote, porque pode ser reposto) ou as Definições ainda o nomearem, a linha fica na base de dados (com `file_deleted_at`), fora do caixote e sem se poder repor, para esse conteúdo o tirar na gravação seguinte; o `cms:media-purge` apaga-a no primeiro dia em que já nada o nomear.
- Histórico: `page.purged`, `entry.purged` ou `media.purged`. Sem webhook: o `*.deleted` saiu quando foi para o caixote, e o site e a API pública não mudam.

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
→ 200 { "user": { "id": 1, "name": "Ana Silva", "email": "ana@exemplo.pt", "is_super_admin": false, "two_factor": false, "recovery_codes_left": 0, "sites": [ … ] } }
```

- Todos os campos são opcionais; muda só o que vier. Devolve `{ user }` no formato de `GET /me`.
- `current_password` é obrigatório para mudar o email (um email diferente do atual) ou a palavra-passe. Errado: 422 em `current_password`.
- Palavra-passe nova: 12 ou mais caracteres, com letras e números, e `password_confirmation` igual. Erros 422 em `password`.
- Email já usado por outra conta: 422 em `email`.
- Uma palavra-passe nova termina as outras sessões (as do painel e os tokens). A sessão que a mudou continua aberta; um pedido com token mantém esse token.
- Histórico: `user.updated` com `{ "fields": ["name", "email"] }` e `user.password_changed`, nunca os valores.

### Verificação em dois passos

Com uma aplicação de autenticação (Google Authenticator, Microsoft Authenticator, 1Password…): códigos de 6 algarismos que mudam a cada 30 segundos (TOTP), mais 8 códigos de recuperação para entrar sem o telemóvel. Feita com `pragmarx/google2fa` e `bacon/bacon-qr-code` (as bibliotecas que o Laravel Fortify usa por baixo) em `App\Support\TwoFactor`, sem o Fortify. O segredo e os códigos de recuperação ficam cifrados com a `APP_KEY` (colunas `two_factor_*` de `users`) e nunca saem na API depois de mostrados.

**Entrar.** `POST /api/admin/login` com a palavra-passe certa de uma conta com a verificação ligada responde `200 { "two_factor": true }` e não abre sessão nem dá token. O painel pede o código e manda outra vez `email` e `password`, agora com `code` (da aplicação) ou `recovery_code`:

```json
{ "email": "ana@exemplo.pt", "password": "…", "code": "123456" }
{ "email": "ana@exemplo.pt", "password": "…", "recovery_code": "abcde-12345" }
```

- O servidor não guarda nada entre os dois pedidos: funciona igual com sessão e com token.
- Código errado ou já usado: 422 em `code` (ou `recovery_code`) e `auth.failed` com `{ "reason": "two_factor" }` no histórico. Contam para o limite do login (5 por minuto por email e IP) e, além disso, cada conta aceita 5 códigos errados, venham de onde vierem: depois, 429 com `Retry-After` durante 5 minutos. Só contam os códigos errados depois da palavra-passe certa, por isso quem não a sabe não bloqueia a conta de ninguém. Um código certo põe a contagem a zero.
- Cada código da aplicação serve uma só vez (vale cerca de 90 segundos: o período de 30 s e um de cada lado). Cada código de recuperação serve uma vez e sai da lista; maiúsculas, espaços e o hífen não contam. Os 5 códigos errados por conta contam-se um pedido de cada vez, mesmo quando chegam vários ao mesmo tempo; se a mesma conta tiver tantos pedidos que um espera mais de 5 s, esse recebe 429 com `Retry-After: 5`, sem contar como código errado.
- `auth.login` leva `{ "two_factor": "code" }` ou `{ "two_factor": "recovery" }`.

**Ligar, em A minha conta** (qualquer utilizador com sessão; 10 pedidos por minuto, como `PATCH /me`):

| Pedido | Corpo | Resposta |
| --- | --- | --- |
| `POST /me/two-factor` | `{ "current_password": "…" }` | `{ "secret", "otpauth_url", "qr_svg" }`: segredo novo, ainda desligado (substitui um que não foi confirmado). 422 em `two_factor` se já estiver ligada. |
| `POST /me/two-factor/confirm` | `{ "code": "123456" }` | `{ "recovery_codes": [8], "user" }`: liga-a. Código errado: 422 em `code`. Histórico: `user.two_factor_enabled`. |
| `POST /me/two-factor/recovery-codes` | `{ "current_password": "…" }` | `{ "recovery_codes": [8], "user" }`: os antigos deixam de servir. Histórico: `user.recovery_codes_regenerated`. |
| `DELETE /me/two-factor` | `{ "current_password": "…" }` | `{ "user" }`: desliga-a. Histórico: `user.two_factor_disabled`. |

Palavra-passe atual errada: 422 em `current_password`. Os códigos de recuperação só se veem na resposta que os cria.

**Telemóvel perdido.** O super admin desliga a verificação de outra conta em Utilizadores (`DELETE /api/admin/users/{user}/two-factor`, devolve o utilizador com `two_factor: false`; a sua própria, 422: desliga-se em A minha conta, com a palavra-passe). Se for o único super admin, no servidor: `php artisan cms:two-factor-off email@da.conta` (funciona também depois de uma `APP_KEY` perdida, que deixa os segredos ilegíveis). Em `GET /users`, cada conta traz `two_factor` (ligada ou não).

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

Ações: `page.created|updated|published|unpublished|draft_saved|draft_discarded|deleted|restored|purged`, `entry.*` (as mesmas), `media.uploaded|deleted|restored|purged`, `menu.created|updated|deleted`, `settings.updated`, `collection.saved|deleted`.

Eventos de segurança, que só aparecem a quem gere o site (owner ou super admin):

| Ação | `subject_type` | `user` | `changes` |
| --- | --- | --- | --- |
| `auth.login` | `user` (quem entrou) | quem entrou | `{ "via": "session" }` ou `{ "via": "token" }`, com `"two_factor": "code"` ou `"recovery"` se a conta tiver a verificação em dois passos |
| `auth.failed` | nenhum | nenhum | `{ "email": "…" }` (o email tentado); `"reason": "two_factor"` se a palavra-passe estava certa e o código não |
| `user.created` | `user` | o super admin | `{ "is_super_admin": false }` |
| `user.updated` | `user` | o super admin, ou o próprio em "A minha conta" | `{ "fields": ["name", "password"] }` (só os nomes) |
| `user.password_changed` | `user` | o próprio (em "A minha conta") | `{}` |
| `auth.password_reset` | `user` | o próprio (pelo link do email) | `{}` |
| `user.two_factor_enabled`, `user.recovery_codes_regenerated` | `user` | o próprio | `{}` |
| `user.two_factor_disabled` | `user` | o próprio, o super admin, ou nenhum (pela consola) | `{}` ou `{ "via": "console" }` |
| `user.deleted` | `user` | o super admin | `{}` |
| `member.added` | `user` (o membro) | quem o juntou | `{ "role": "editor" }` |
| `member.role_changed` | `user` | quem mudou | `{ "from": "editor", "to": "viewer" }` |
| `member.removed` | `user` | quem retirou | `{ "role": "viewer" }` |
| `api_key.created` | `api_key` | quem criou | `{ "abilities": ["read"] }` |
| `api_key.revoked` | `api_key` | quem revogou | `{}` |
| `webhook.created`, `webhook.deleted`, `webhook.secret_rotated` | `webhook` | quem fez | `{}` |
| `webhook.updated` | `webhook` | quem mudou | `{ "fields": ["name"] }` |

Nunca entram palavras-passe, códigos, chaves, segredos nem o URL de um webhook (pode levar um token). Os eventos de entrada e de contas ficam no site da instalação. As mensagens do formulário de contacto não entram no histórico.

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

- Nos blocos, no SEO e nas definições, os ficheiros vêm como objetos `{ id, url, filename, mime_type, size, width, height, alt }` (o site em Blade recebe os mesmos). `mime_type` serve, por exemplo, para o `<source type>` de um vídeo; `width` e `height` são `null` num vídeo. Blocos escondidos não aparecem.
- Itens de menu que apontam para páginas ou registos não publicados (ou no lixo) não aparecem, nem os seus sub-itens. Itens do tipo `entry` têm `url: null` e trazem `entry: { collection, slug }` para o front-end montar o link.
- `?preview=1` com uma chave que tenha a permissão `preview` mostra também rascunhos (sem cache): as páginas que ainda não estão publicadas. As alterações gravadas numa página publicada (o `draft`) só aparecem no painel e na sua pré-visualização, nunca na API pública.
- SDK: `cms.pages()`, `cms.page(path)`, `cms.menu(handle)`, `cms.settings()`.
