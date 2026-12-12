import { reactive } from 'vue';
import { api } from '../api';
import { DEMO_BLOCKS, DEMO_MENUS, DEMO_PAGES, DEMO_SETTINGS, demoPage } from './demoBlocks';
import { renderDemoBlocks } from './demoRenderer';

/**
 * Everything the page screens ask the server goes through here.
 *
 * The pages, blocks and preview routes are being built in parallel on the
 * backend. Until a route exists (it answers 404), the editor falls back to
 * demo data so the screens can be designed and tried; `demo.active` tells the
 * screens to say so. Once the routes ship, the fallbacks never run.
 */
export const demo = reactive({ active: false });

/** List routes answer {data: [...]}. */
const unwrap = (response) => response?.data ?? response;

async function withDemo(call, fallback) {
    try {
        return await call();
    } catch (error) {
        if (error.status !== 404 && error.status !== 405) {
            throw error;
        }
        demo.active = true;
        return fallback();
    }
}

export function listBlocks() {
    return withDemo(async () => unwrap(await api('/blocks')), () => DEMO_BLOCKS);
}

export function listPages(siteId) {
    return withDemo(async () => unwrap(await api(`/sites/${siteId}/pages`)), () => DEMO_PAGES);
}

export function getPage(siteId, pageId) {
    return withDemo(() => api(`/sites/${siteId}/pages/${pageId}`), () => demoPage(pageId));
}

export function savePage(siteId, pageId, payload) {
    return withDemo(
        () => api(`/sites/${siteId}/pages/${pageId}`, { method: 'PATCH', body: payload }),
        () => ({ ...payload, id: pageId, updated_at: new Date().toISOString() }),
    );
}

export function createPage(siteId, payload) {
    return api(`/sites/${siteId}/pages`, { method: 'POST', body: payload });
}

/**
 * The HTML of a draft's blocks, drawn by the server with the public site's
 * views. Each block's root element carries data-block-id.
 */
export async function renderPreview(siteId, page) {
    return withDemo(
        async () => (await api(`/sites/${siteId}/preview/render`, { method: 'POST', body: { page } })).html,
        () => renderDemoBlocks(page.blocks),
    );
}

export function listMenus(siteId) {
    return withDemo(async () => unwrap(await api(`/sites/${siteId}/menus`)), () => JSON.parse(JSON.stringify(DEMO_MENUS)));
}

export function saveMenu(siteId, menu) {
    return withDemo(
        () => api(`/sites/${siteId}/menus/${menu.id}`, { method: 'PUT', body: { name: menu.name, items: menu.items } }),
        () => menu,
    );
}

export function getSettings(siteId) {
    return withDemo(() => api(`/sites/${siteId}/settings`), () => JSON.parse(JSON.stringify(DEMO_SETTINGS)));
}

export function saveSettings(siteId, values) {
    return withDemo(() => api(`/sites/${siteId}/settings`, { method: 'PATCH', body: { values } }), () => ({ values }));
}
