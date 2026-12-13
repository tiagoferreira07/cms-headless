import assert from 'node:assert/strict';
import { test } from 'node:test';
import { buildQuery, CmsError, createClient } from '../src/index.js';

function fakeFetch(responses) {
    const calls = [];
    const fn = async (url, init) => {
        calls.push({ url, init });
        const [status, body] = responses.shift() ?? [200, { data: [] }];
        return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
    };
    fn.calls = calls;
    return fn;
}

test('buildQuery turns filters, sort and options into the API query string', () => {
    const query = decodeURIComponent(buildQuery({
        filter: { category: 'web', year: { gte: 2025 }, tags: ['a', 'b'], link: null },
        sort: ['-year', 'title'],
        page: 2,
        perPage: 10,
        fields: ['title', 'image'],
        include: 'author',
        preview: true,
    }));

    assert.equal(query, '?filter[category]=web&filter[year][gte]=2025&filter[tags][in]=a,b&filter[link][null]=1&sort=-year,title&page=2&per_page=10&fields=title,image&include=author&preview=1');
    assert.equal(buildQuery(), '');
});

test('list sends the key and returns data, meta and links', async () => {
    const fetch = fakeFetch([[200, { data: [{ id: '1', data: { title: 'A' } }], meta: { last_page: 1 }, links: {} }]]);
    const cms = createClient({ url: 'https://cms.test/', apiKey: 'cms_x_y', fetch });

    const result = await cms.list('projects', { sort: '-year' });

    assert.equal(result.data[0].data.title, 'A');
    assert.equal(fetch.calls[0].url, 'https://cms.test/api/v1/content/projects?sort=-year');
    assert.equal(fetch.calls[0].init.headers.Authorization, 'Bearer cms_x_y');
});

test('get and single return null for 404 and throw CmsError for other errors', async () => {
    const fetch = fakeFetch([[404, { message: 'Not found' }], [422, { message: 'Bad', errors: { filter: ['Unknown field'] } }]]);
    const cms = createClient({ url: 'https://cms.test', apiKey: 'k', fetch });

    assert.equal(await cms.get('projects', 'missing'), null);
    await assert.rejects(cms.list('projects', { filter: { nope: 1 } }), (error) => {
        assert.ok(error instanceof CmsError);
        assert.equal(error.status, 422);
        assert.deepEqual(error.errors.filter, ['Unknown field']);
        return true;
    });
});

test('all walks every page', async () => {
    const fetch = fakeFetch([
        [200, { data: [{ id: '1' }, { id: '2' }], meta: { last_page: 2 } }],
        [200, { data: [{ id: '3' }], meta: { last_page: 2 } }],
    ]);
    const cms = createClient({ url: 'https://cms.test', apiKey: 'k', fetch });

    const ids = [];
    for await (const entry of cms.all('projects')) ids.push(entry.id);

    assert.deepEqual(ids, ['1', '2', '3']);
    assert.match(fetch.calls[1].url, /page=2/);
});

test('fetch options are passed through (e.g. Next.js revalidate)', async () => {
    const fetch = fakeFetch([[200, { data: [] }]]);
    const cms = createClient({ url: 'https://cms.test', apiKey: 'k', fetch, fetchOptions: { next: { revalidate: 60 } } });

    await cms.collections({ next: { tags: ['cms'] } });

    assert.deepEqual(fetch.calls[0].init.next, { tags: ['cms'] });
});

test('config is checked', () => {
    assert.throws(() => createClient({ apiKey: 'k' }), /url/);
    assert.throws(() => createClient({ url: 'https://cms.test' }), /apiKey/);
});

test('page asks for a path and returns null when there is none', async () => {
    const fetch = fakeFetch([[200, { data: { id: 'p1', path: '/servicos', blocks: [] } }], [404, { message: 'No published page at this path.' }]]);
    const cms = createClient({ url: 'https://cms.test', apiKey: 'k', fetch });

    assert.equal((await cms.page('/servicos')).id, 'p1');
    assert.equal(decodeURIComponent(fetch.calls[0].url), 'https://cms.test/api/v1/pages?path=/servicos');
    assert.equal(await cms.page('/nada'), null);
});

test('menu and settings read their endpoints', async () => {
    const fetch = fakeFetch([[200, { data: { handle: 'topo', items: [] } }], [200, { data: { email: 'ola@exemplo.pt' } }]]);
    const cms = createClient({ url: 'https://cms.test', apiKey: 'k', fetch });

    assert.equal((await cms.menu('topo')).handle, 'topo');
    assert.equal((await cms.settings()).email, 'ola@exemplo.pt');
    assert.equal(fetch.calls[0].url, 'https://cms.test/api/v1/menus/topo');
    assert.equal(fetch.calls[1].url, 'https://cms.test/api/v1/settings');
});
