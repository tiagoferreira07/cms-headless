/**
 * A stand-in for the server's preview renderer, used only while
 * POST /preview/render does not exist yet. It draws plain, neutral versions of
 * the base components so the editor can be tried end to end. The real look
 * comes from each client's Blade views.
 */
const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

function image(value, ratio = '4/3') {
    const media = Array.isArray(value) ? value[0] : value;
    if (media?.url) {
        return `<img src="${esc(media.url)}" alt="${esc(media.alt)}" style="aspect-ratio:${ratio}">`;
    }
    return `<div class="ph" style="aspect-ratio:${ratio}"></div>`;
}

function button(label, url, ghost = false) {
    return label ? `<a class="btn${ghost ? ' ghost' : ''}" href="${esc(url || '#')}">${esc(label)}</a>` : '';
}

const VIEWS = {
    hero: (d) => {
        const media = d.layout === 'só texto' ? '' : `<div class="hero-media">${image(d.image, '5/4')}</div>`;
        return `<section class="hero ${d.layout === 'só texto' ? 'solo' : ''}"><div class="wrap hero-grid"><div>
            ${d.eyebrow ? `<p class="eyebrow">${esc(d.eyebrow)}</p>` : ''}
            <h1>${esc(d.title) || '<span class="empty">Título</span>'}</h1>
            ${d.text ? `<p class="lead">${esc(d.text)}</p>` : ''}
            ${button(d.button_label, d.button_url)}
        </div>${media}</div></section>`;
    },
    text: (d) => `<section class="block"><div class="wrap ${d.width === 'larga' ? '' : 'narrow'}">
        ${d.title ? `<h2>${esc(d.title)}</h2>` : ''}<div class="prose">${d.body || '<p class="empty">Texto</p>'}</div></div></section>`,
    'image-text': (d) => `<section class="block"><div class="wrap split ${d.image_right ? '' : 'flip'}">
        <div>${d.title ? `<h2>${esc(d.title)}</h2>` : ''}<div class="prose">${d.body || ''}</div></div>
        <div>${image(d.image)}</div></div></section>`,
    cards: (d) => `<section class="block"><div class="wrap">
        ${d.title ? `<h2>${esc(d.title)}</h2>` : ''}
        <div class="grid">${(d.items ?? []).map((item, i) => `<article class="card"><span class="num">0${i + 1}</span><h3>${esc(item.title)}</h3><p>${esc(item.text)}</p></article>`).join('')}</div>
    </div></section>`,
    gallery: (d) => {
        const images = d.images?.length ? d.images : [null, null, null];
        return `<section class="block"><div class="wrap">${d.title ? `<h2>${esc(d.title)}</h2>` : ''}
        <div class="grid" style="--cols:${esc(d.columns || 3)}">${images.map((img) => image(img, '1/1')).join('')}</div></div></section>`;
    },
    testimonials: (d) => `<section class="block tint"><div class="wrap">
        ${d.title ? `<h2>${esc(d.title)}</h2>` : ''}
        <div class="grid two">${(d.items ?? []).map((item) => `<figure class="quote"><blockquote>“${esc(item.quote)}”</blockquote><figcaption><strong>${esc(item.name)}</strong> · ${esc(item.role)}</figcaption></figure>`).join('')}</div>
    </div></section>`,
    faq: (d) => `<section class="block"><div class="wrap narrow">
        ${d.title ? `<h2>${esc(d.title)}</h2>` : ''}
        ${(d.items ?? []).map((item) => `<details class="faq"><summary>${esc(item.question)}</summary><p>${esc(item.answer)}</p></details>`).join('')}
    </div></section>`,
    cta: (d) => `<section class="block"><div class="wrap"><div class="cta">
        <div><h2>${esc(d.title) || '<span class="empty">Título</span>'}</h2>${d.text ? `<p>${esc(d.text)}</p>` : ''}</div>
        ${button(d.button_label, d.button_url)}
    </div></div></section>`,
    'contact-form': (d) => `<section class="block"><div class="wrap narrow">
        ${d.title ? `<h2>${esc(d.title)}</h2>` : ''}${d.text ? `<p>${esc(d.text)}</p>` : ''}
        <form class="form" onsubmit="return false"><label>Nome<input></label><label>Email<input></label><label>Mensagem<textarea rows="4"></textarea></label><button class="btn" type="button">Enviar</button></form>
    </div></section>`,
    'collection-list': (d) => `<section class="block"><div class="wrap">
        ${d.title ? `<h2>${esc(d.title)}</h2>` : ''}
        <div class="grid">${Array.from({ length: Math.min(d.limit || 3, 6) }, (_, i) => `<article>${image(null, '3/2')}<h3>${esc(d.collection || 'registo')} ${i + 1}</h3></article>`).join('')}</div>
    </div></section>`,
};

export function renderDemoBlocks(blocks) {
    return blocks
        .filter((block) => !block.hidden)
        .map((block) => {
            const view = VIEWS[block.type];
            const html = view ? view(block.data ?? {}) : `<section class="block"><div class="wrap"><p class="empty">Componente “${esc(block.type)}” sem pré-visualização.</p></div></section>`;
            return html.replace('<section', `<section data-block-id="${esc(block.id)}"`);
        })
        .join('\n');
}

/** A whole page for the iframe: header, the block list (data-cms-blocks) and footer. */
export function demoDocument(siteName = 'O seu site') {
    return `<!doctype html><html lang="pt-PT"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<style>
*{box-sizing:border-box}body{margin:0;font:16px/1.6 ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:#1d1d1b;background:#fbfaf7}
.wrap{max-width:1120px;margin:0 auto;padding:0 32px}.narrow{max-width:720px}
header.site,footer.site{border-bottom:1px solid #e6e3dc}footer.site{border-top:1px solid #e6e3dc;border-bottom:0;color:#77736a;font-size:14px}
header.site .wrap,footer.site .wrap{display:flex;justify-content:space-between;align-items:center;height:68px}
header.site nav{display:flex;gap:28px;font-size:15px;color:#4a4740}.logo{font-weight:650;letter-spacing:-.01em}
h1{font-size:clamp(36px,5vw,60px);line-height:1.04;letter-spacing:-.025em;margin:0 0 20px;font-weight:600}
h2{font-size:clamp(26px,3vw,34px);line-height:1.15;letter-spacing:-.015em;margin:0 0 28px;font-weight:600}h3{font-size:19px;margin:12px 0 6px;font-weight:600}
.hero{padding:88px 0 72px}.hero-grid{display:grid;grid-template-columns:1.1fr .9fr;gap:56px;align-items:center}.hero.solo .hero-grid{grid-template-columns:1fr;max-width:860px}
.eyebrow{font-size:14px;color:#8a5a2b;margin:0 0 18px;font-weight:500}.lead{font-size:19px;color:#4a4740;max-width:34em;margin:0 0 28px}
.block{padding:64px 0}.tint{background:#f1eee6}.grid{display:grid;grid-template-columns:repeat(var(--cols,3),1fr);gap:24px}.grid.two{--cols:2}
.card{border-top:1px solid #1d1d1b;padding-top:16px}.card p{color:#5b584f;margin:0}.num{font:13px ui-monospace,monospace;color:#8a8579}
.split{display:grid;grid-template-columns:1fr 1fr;gap:56px;align-items:center}.split.flip>div:first-child{order:2}
.ph{background:repeating-linear-gradient(135deg,#e9e5dc 0 10px,#e3dfd5 10px 20px);border-radius:4px;width:100%}img{width:100%;object-fit:cover;border-radius:4px;display:block}
.quote{margin:0;background:#fff;padding:28px;border-radius:4px}.quote blockquote{margin:0 0 16px;font-size:20px;line-height:1.45}.quote figcaption{font-size:14px;color:#6b675f}
.cta{background:#1d1d1b;color:#fbfaf7;border-radius:6px;padding:44px 48px;display:flex;justify-content:space-between;align-items:center;gap:32px}.cta h2{margin:0 0 6px}.cta p{margin:0;color:#c9c5bb}.cta .btn{background:#fbfaf7;color:#1d1d1b}
.btn{display:inline-block;background:#1d1d1b;color:#fff;text-decoration:none;padding:12px 20px;border-radius:4px;font-weight:500;font-size:15px;border:0}
.faq{border-bottom:1px solid #e6e3dc;padding:16px 0}.faq summary{font-weight:550;cursor:pointer}.faq p{color:#5b584f;margin:10px 0 0}
.form{display:grid;gap:14px}.form label{display:grid;gap:6px;font-size:14px;font-weight:500}.form input,.form textarea{font:inherit;padding:10px 12px;border:1px solid #d6d2c8;border-radius:4px;background:#fff}
.empty{color:#b3ada1}.prose p{margin:0 0 14px;color:#3e3b35}
@media (max-width:820px){.hero-grid,.split{grid-template-columns:1fr;gap:32px}.grid{grid-template-columns:1fr}.cta{flex-direction:column;align-items:flex-start;padding:32px}header.site nav{display:none}.wrap{padding:0 20px}.hero{padding:56px 0}}
</style></head><body>
<header class="site"><div class="wrap"><span class="logo">${esc(siteName)}</span><nav><span>Serviços</span><span>Projetos</span><span>Sobre</span><span>Contactos</span></nav></div></header>
<main data-cms-blocks></main>
<footer class="site"><div class="wrap"><span>© 2026 ${esc(siteName)}</span><span>Porto, Portugal</span></div></footer>
</body></html>`;
}
