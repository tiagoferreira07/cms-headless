import { api } from '../api';

/**
 * Everything the page, menu and settings screens ask the server goes through
 * here. Contract: docs/api-admin-paginas.md. Every call goes to the real API;
 * a failed request throws an ApiError, which the screen shows as an error.
 */

/** List routes answer {data: [...]}. */
const unwrap = (response) => response.data;

export async function listBlocks() {
    return unwrap(await api('/blocks'));
}

export async function listPages(siteId) {
    return unwrap(await api(`/sites/${siteId}/pages`));
}

export function getPage(siteId, pageId) {
    return api(`/sites/${siteId}/pages/${pageId}`);
}

export function savePage(siteId, pageId, payload) {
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
    return (await api(`/sites/${siteId}/preview/render`, { method: 'POST', body: { page } })).html;
}

export async function listMenus(siteId) {
    return unwrap(await api(`/sites/${siteId}/menus`));
}

export function createMenu(siteId, menu) {
    return api(`/sites/${siteId}/menus`, { method: 'POST', body: menu });
}

/** Saves the whole tree and returns the menu as stored, with real ids for new items. */
export function saveMenu(siteId, menu) {
    return api(`/sites/${siteId}/menus/${menu.id}`, { method: 'PUT', body: { name: menu.name, items: menu.items } });
}

export function getSettings(siteId) {
    return api(`/sites/${siteId}/settings`);
}

export function saveSettings(siteId, values) {
    return api(`/sites/${siteId}/settings`, { method: 'PATCH', body: { values } });
}
