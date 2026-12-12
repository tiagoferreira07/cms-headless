import { reactive } from 'vue';
import { api } from '../api';
import { DEMO_BLOCKS, DEMO_MENUS, DEMO_PAGES, DEMO_SETTINGS, demoPage } from './demoBlocks';
import { renderDemoBlocks } from './demoRenderer';

/**
 * Everything the page screens ask the server goes through here.
 *
 * The pages, menus and settings routes are being built in parallel on the
 * backend. Whether each feature runs on demo data is decided once, by one
 * read: GET /blocks for pages, GET /menus and GET /settings for the others.
 * Only a 404 there turns demo mode on. After that, a 404 is a real error,
 * and saves never pretend to succeed while the real routes exist.
 */
export const demo = reactive({
    pages: false,
    menus: false,
    settings: false,
    get active() {
        return this.pages || this.menus || this.settings;
    },
});

/** List routes answer {data: [...]}. */
const unwrap = (response) => response?.data ?? response;

const probes = {};

/** True when the feature's routes do not exist yet. Asked once per feature. */
function isDemo(feature, path) {
    probes[feature] ??= api(path).then(
        () => false,
        (error) => {
            if (error.status === 404) {
                demo[feature] = true;
                return true;
            }
            delete probes[feature];
            throw error;
        },
    );
    return probes[feature];
}

const pagesDemo = () => isDemo('pages', '/blocks');
const menusDemo = (siteId) => isDemo('menus', `/sites/${siteId}/menus`);
const settingsDemo = (siteId) => isDemo('settings', `/sites/${siteId}/settings`);

export async function listBlocks() {
    return (await pagesDemo()) ? DEMO_BLOCKS : unwrap(await api('/blocks'));
}

export async function listPages(siteId) {
    return (await pagesDemo()) ? DEMO_PAGES : unwrap(await api(`/sites/${siteId}/pages`));
}

export async function getPage(siteId, pageId) {
    return (await pagesDemo()) ? demoPage(pageId) : api(`/sites/${siteId}/pages/${pageId}`);
}

export async function savePage(siteId, pageId, payload) {
    if (await pagesDemo()) {
        return { ...payload, id: pageId, updated_at: new Date().toISOString() };
    }
    return api(`/sites/${siteId}/pages/${pageId}`, { method: 'PATCH', body: payload });
}

export function createPage(siteId, payload) {
    return api(`/sites/${siteId}/pages`, { method: 'POST', body: payload });
}

/**
 * The HTML of a draft's blocks, drawn by the server with the public site's
 * views. Each block's root element carries data-block-id.
 */
export async function renderPreview(siteId, page) {
    if (await pagesDemo()) {
        return renderDemoBlocks(page.blocks);
    }
    return (await api(`/sites/${siteId}/preview/render`, { method: 'POST', body: { page } })).html;
}

export async function listMenus(siteId) {
    return (await menusDemo(siteId)) ? JSON.parse(JSON.stringify(DEMO_MENUS)) : unwrap(await api(`/sites/${siteId}/menus`));
}

/** Saves the whole tree and returns the menu as stored, with real ids for new items. */
export async function saveMenu(siteId, menu) {
    if (await menusDemo(siteId)) {
        const real = (id) => id?.replace(/^new-/, 'demo-') ?? null;
        return { ...menu, items: menu.items.map((item) => ({ ...item, id: real(item.id), parent_id: real(item.parent_id) })) };
    }
    return unwrap(await api(`/sites/${siteId}/menus/${menu.id}`, { method: 'PUT', body: { name: menu.name, items: menu.items } }));
}

export async function getSettings(siteId) {
    return (await settingsDemo(siteId)) ? JSON.parse(JSON.stringify(DEMO_SETTINGS)) : api(`/sites/${siteId}/settings`);
}

export async function saveSettings(siteId, values) {
    if (await settingsDemo(siteId)) {
        return { values };
    }
    return api(`/sites/${siteId}/settings`, { method: 'PATCH', body: { values } });
}
