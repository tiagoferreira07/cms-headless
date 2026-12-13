/**
 * Client for the CMS public API (/api/v1).
 * No dependencies: runs anywhere with fetch (Node 18+, browsers, Next.js, Nuxt, Deno, Bun, edge runtimes).
 *
 * @example
 * const cms = createClient({ url: 'https://cms.example.com', apiKey: process.env.CMS_API_KEY });
 * const { data } = await cms.list('projects', { filter: { year: { gte: 2025 } }, sort: '-year' });
 */

export class CmsError extends Error {
    /**
     * @param {number} status
     * @param {string} message
     * @param {Record<string, string[]>} [errors]
     */
    constructor(status, message, errors = {}) {
        super(message);
        this.name = 'CmsError';
        this.status = status;
        this.errors = errors;
    }
}

/** filter, sort, page… → the query string the API expects. */
export function buildQuery(options = {}) {
    const params = new URLSearchParams();
    const list = (value) => (Array.isArray(value) ? value.join(',') : String(value));

    for (const [field, condition] of Object.entries(options.filter ?? {})) {
        if (condition !== null && typeof condition === 'object' && !Array.isArray(condition)) {
            for (const [operator, value] of Object.entries(condition)) {
                params.append(`filter[${field}][${operator}]`, list(value));
            }
        } else if (Array.isArray(condition)) {
            params.append(`filter[${field}][in]`, list(condition));
        } else if (condition === null) {
            params.append(`filter[${field}][null]`, '1');
        } else {
            params.append(`filter[${field}]`, String(condition));
        }
    }
    if (options.sort) params.set('sort', list(options.sort));
    if (options.page) params.set('page', String(options.page));
    if (options.perPage) params.set('per_page', String(options.perPage));
    if (options.fields) params.set('fields', list(options.fields));
    if (options.include) params.set('include', list(options.include));
    if (options.preview) params.set('preview', '1');
    if (options.path) params.set('path', options.path);

    const query = params.toString();
    return query ? `?${query}` : '';
}

/**
 * @param {import('./index').ClientConfig} config
 * @returns {import('./index').CmsClient}
 */
export function createClient(config) {
    const { url, apiKey, preview = false, headers = {}, fetchOptions = {} } = config ?? {};
    const fetchImpl = config?.fetch ?? globalThis.fetch;

    if (!url) throw new TypeError('createClient: "url" is required (the CMS address, e.g. https://cms.example.com).');
    if (!apiKey) throw new TypeError('createClient: "apiKey" is required (create one in the panel, under API keys).');
    if (!fetchImpl) throw new TypeError('createClient: no fetch available. Use Node 18+ or pass { fetch }.');

    const base = url.replace(/\/+$/, '') + '/api/v1';

    async function request(path, options = {}, perCall = {}) {
        const response = await fetchImpl(base + path + buildQuery({ preview, ...options }), {
            ...fetchOptions,
            ...perCall,
            headers: { Accept: 'application/json', Authorization: `Bearer ${apiKey}`, ...headers, ...perCall.headers },
        });

        const body = await response.json().catch(() => null);
        if (!response.ok) {
            throw new CmsError(response.status, body?.message ?? `CMS request failed with ${response.status}`, body?.errors);
        }
        return body;
    }

    /** Returns null for 404, so pages can show "not found" without a try/catch. */
    async function orNull(promise) {
        try {
            return (await promise).data;
        } catch (error) {
            if (error instanceof CmsError && error.status === 404) return null;
            throw error;
        }
    }

    const enc = encodeURIComponent;

    return {
        request,

        async collections(perCall) {
            return (await request('/collections', {}, perCall)).data;
        },

        list(collection, options = {}, perCall) {
            return request(`/content/${enc(collection)}`, options, perCall);
        },

        get(collection, idOrSlug, options = {}, perCall) {
            return orNull(request(`/content/${enc(collection)}/${enc(idOrSlug)}`, options, perCall));
        },

        single(collection, options = {}, perCall) {
            return orNull(request(`/content/${enc(collection)}`, options, perCall));
        },

        /** Published pages: [{id, parent_id, title, path, published_at, updated_at}]. */
        async pages(options = {}, perCall) {
            return (await request('/pages', options, perCall)).data;
        },

        /** The page at a path (e.g. "/servicos/web"), with blocks and SEO, or null. */
        page(path, options = {}, perCall) {
            return orNull(request('/pages', { ...options, path }, perCall));
        },

        /** A menu as a tree ({handle, name, items: [{label, url, children…}]}), or null. */
        menu(handle, options = {}, perCall) {
            return orNull(request(`/menus/${enc(handle)}`, options, perCall));
        },

        /** The site settings (identity, contacts, social networks, default SEO). */
        async settings(options = {}, perCall) {
            return (await request('/settings', options, perCall)).data;
        },

        async *all(collection, options = {}, perCall) {
            let page = 1;
            while (true) {
                const result = await request(`/content/${enc(collection)}`, { perPage: 100, ...options, page }, perCall);
                yield* result.data;
                if (page >= result.meta.last_page) return;
                page++;
            }
        },
    };
}
