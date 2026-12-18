# @cms-headless/client

Cliente para a API pública do CMS, mais a verificação da assinatura dos webhooks. Não tem dependências e funciona em Node 18+, no browser, em Next.js, Nuxt, Deno, Bun e edge runtimes.

## Instalar

```bash
npm install @cms-headless/client
```

Antes da primeira publicação no npm, instala a partir da pasta: `npm install ../cms-headless/packages/cms-client`.

## Ler conteúdo

```js
import { createClient } from '@cms-headless/client';

const cms = createClient({
  url: 'https://cms.exemplo.pt',
  apiKey: process.env.CMS_API_KEY, // cms_… (painel › Chaves de API)
});

// Lista com filtros, ordenação e paginação
const { data, meta } = await cms.list('projetos', {
  filter: { categoria: 'web', ano: { gte: 2025 } },
  sort: ['-ano', 'titulo'],
  perPage: 12,
  page: 1,
  fields: ['titulo', 'imagem'],
});

// Um registo pelo slug ou id (null se não existir ou não estiver publicado)
const projeto = await cms.get('projetos', 'website-para-pastelaria', { include: ['autor'] });

// Um singleton
const contactos = await cms.single('contactos');

// Todos os registos, página a página
for await (const entry of cms.all('projetos')) {
  console.log(entry.slug);
}

// Esquema das coleções do site
const collections = await cms.collections();
```

## Páginas, menus e definições

```js
// Uma página pelo caminho, com os blocos e o SEO (null se não estiver publicada)
const pagina = await cms.page('/servicos/web');
for (const bloco of pagina.blocks) {
  // bloco.type: hero, text, image-text, gallery, cards, testimonials, faq, cta, contact-form, collection-list
  // bloco.data: os campos do componente; imagens já vêm como { url, alt, width, height }
}

// Todas as páginas publicadas ({ id, parent_id, title, path }), para rotas e sitemap
const paginas = await cms.pages();

// Um menu em árvore: { handle, name, items: [{ label, url, open_in_new_tab, children }] }
const topo = await cms.menu('topo');

// Definições do site: logótipo, cores, contactos, redes sociais, SEO por omissão
const definicoes = await cms.settings();
```

Filtros: `{ campo: valor }` (igual), `{ campo: { gte: 10 } }` (operadores `eq ne gt gte lt lte contains in null`), `{ campo: ['a', 'b'] }` (um de) e `{ campo: null }` (vazio).

Os erros chegam como `CmsError`, com `status`, `message` e `errors` (os erros de validação por campo).

### Tipos (TypeScript)

```ts
type Projeto = { titulo: string; ano: number; imagem: import('@cms-headless/client').Media | null };
const { data } = await cms.list<Projeto>('projetos');
data[0].data.titulo; // string
```

### Next.js (App Router)

```js
const cms = createClient({
  url: process.env.CMS_URL,
  apiKey: process.env.CMS_API_KEY,
  fetchOptions: { next: { revalidate: 300, tags: ['cms'] } },
});
```

Usa a chave só no servidor (Server Components, route handlers). Uma chave com a permissão `preview` nunca deve ir para o browser.

## Webhooks

O CMS assina cada entrega com o segredo do webhook (`whsec_…`, mostrado uma vez no painel). Confirma sempre a assinatura antes de agir:

```js
// app/api/cms-webhook/route.js (Next.js)
import { revalidateTag } from 'next/cache';
import { verifyWebhook } from '@cms-headless/client/webhooks';

export async function POST(request) {
  const body = await request.text(); // o corpo em bruto, não request.json()
  try {
    const event = await verifyWebhook({ secret: process.env.CMS_WEBHOOK_SECRET, body, headers: request.headers });
    if (event.event.startsWith('entry.')) revalidateTag('cms');
    return new Response('ok');
  } catch {
    return new Response('invalid signature', { status: 401 });
  }
}
```

`verifyWebhook` recusa assinaturas erradas, corpos alterados e entregas com mais de 5 minutos (para impedir que um pedido capturado seja repetido). O `event.id` é igual em todas as tentativas de uma entrega, por isso podes usá-lo para ignorar duplicados.

Eventos: `entry.created`, `entry.updated`, `entry.published`, `entry.unpublished`, `entry.deleted`, `collection.saved`, `collection.deleted`, `media.uploaded`, `media.deleted`, e `ping` (botão "Enviar teste"). O payload traz só ids e metadados, nunca o conteúdo: para isso, pede o registo pela API.

## Testes

```bash
npm test
```

## Publicar uma versão nova

A publicação é feita pelo GitHub Actions (`.github/workflows/publish-sdk.yml`), com a proveniência do pacote, e ninguém precisa de ter a chave do npm no computador:

1. Muda a `version` no `package.json` (ex.: `0.2.0`), faz o commit e junta-o ao `main`.
2. Envia a etiqueta com a mesma versão: `git tag sdk-v0.2.0 && git push origin sdk-v0.2.0`.
3. O workflow confirma que a etiqueta bate com a versão, corre os testes e publica.

A etiqueta tem de apontar para um commit do `main`. A primeira publicação usa o segredo `NPM_TOKEN` do repositório: um "Granular access token" do npmjs.com com permissão de escrita e a opção de contornar a verificação em dois passos (expira, no máximo, ao fim de 90 dias). Depois de o pacote existir no npm, liga "Trusted publishing" nas definições do pacote, apontado para este repositório e para `publish-sdk.yml`, e apaga o segredo: a partir daí não há chave nenhuma para guardar nem renovar.
