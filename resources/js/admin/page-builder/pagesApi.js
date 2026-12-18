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

/**
 * The page as the editor shows it: on a live page with changes kept by "Gravar" (page.draft), the draft's
 * title, layout, blocks and SEO in place of the published ones. The rest (status, address, draft) stays.
 */
export function editablePage(page) {
    if (!page?.draft) {
        return page;
    }
    const { title, template, blocks, seo } = page.draft;
    return { ...page, title, template, blocks, seo };
}

/** "Descartar alterações": forgets the draft of a live page. Returns the page as the site shows it. */
export function discardPageDraft(siteId, pageId, editVersion) {
    return api(`/sites/${siteId}/pages/${pageId}/draft`, { method: 'DELETE', query: { edit_version: editVersion } });
}

export function savePage(siteId, pageId, payload) {
    return api(`/sites/${siteId}/pages/${pageId}`, { method: 'PATCH', body: payload });
}

/** "Tornar página inicial": the page moves to "/", the old home page gets an address from its title. Returns the page. */
export function makeHomePage(siteId, pageId) {
    return api(`/sites/${siteId}/pages/${pageId}/home`, { method: 'POST' });
}

export function createPage(siteId, payload) {
    return api(`/sites/${siteId}/pages`, { method: 'POST', body: payload });
}

/** Moves the page to the bin. The API answers 422 (key "page") when it has sub-pages. */
export function deletePage(siteId, pageId) {
    return api(`/sites/${siteId}/pages/${pageId}`, { method: 'DELETE' });
}

/** A draft copy, "Título (cópia)" at "…-copia". Returns the new page. */
export function duplicatePage(siteId, pageId) {
    return api(`/sites/${siteId}/pages/${pageId}/duplicate`, { method: 'POST' });
}

/**
 * Moves pages in the tree. items: [{ id, parent_id, sort_order }], only the
 * pages that changed. Returns the whole list again, in the new order.
 */
export async function reorderPages(siteId, items) {
    return unwrap(await api(`/sites/${siteId}/pages/reorder`, { method: 'POST', body: { items } }));
}

/** The page's saved versions, newest first (up to 50), each with its author in "user". */
export function listPageRevisions(siteId, pageId) {
    return api(`/sites/${siteId}/pages/${pageId}/revisions`);
}

/**
 * Puts back a version's title, blocks and SEO. Saving creates a new version; returns the page. On a live page
 * the version goes to the draft, like "Gravar".
 */
export function restorePageRevision(siteId, pageId, revisionId, editVersion) {
    return api(`/sites/${siteId}/pages/${pageId}/revisions/${revisionId}/restore`, { method: 'POST', body: { edit_version: editVersion } });
}

/** True when the page is published and its date has arrived. */
export function isLive(page, now = new Date()) {
    return page?.status === 'published' && !!page.published_at && new Date(page.published_at) <= now;
}

/** True when the page is published with a date still to come. */
export function isScheduled(page, now = new Date()) {
    return page?.status === 'published' && !!page.published_at && new Date(page.published_at) > now;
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

/**
 * The whole home page drawn with these Aparência values, without saving them. Validates like
 * saveSettings (errors in "values.<handle>"); a site without a home page answers 422 with only a message.
 */
export async function previewAppearance(siteId, values) {
    return (await api(`/sites/${siteId}/appearance/preview`, { method: 'POST', body: { values } })).html;
}
