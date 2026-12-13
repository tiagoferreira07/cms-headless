import { reactive } from 'vue';
import { api } from './api';

/** App-wide state: who is signed in, the sites they can open, the current site's collections. */
export const session = reactive({
    user: null,
    loaded: false,
    sites: [],
    collections: [],
    collectionsSiteId: null,
    notice: null,
    /** Contact form messages not read yet, for the sidebar. */
    unread: { siteId: null, count: 0, loadedAt: 0, version: 0 },
});

export async function loadUser() {
    try {
        session.user = (await api('/me')).user;
    } catch {
        session.user = null;
    }
    session.loaded = true;
}

export async function loadSites() {
    session.sites = await api('/sites');
    return session.sites;
}

export async function loadCollections(siteId, force = false) {
    if (!force && session.collectionsSiteId === siteId) {
        return session.collections;
    }
    session.collections = await api(`/sites/${siteId}/collections`);
    session.collectionsSiteId = siteId;
    return session.collections;
}

/**
 * Counts the site's unread messages for the sidebar. The sidebar is drawn
 * again on every screen, so a count younger than a minute is kept.
 */
export async function loadUnreadCount(siteId, force = false) {
    const unread = session.unread;
    if (!force && unread.siteId === siteId && Date.now() - unread.loadedAt < 60000) {
        return;
    }
    if (unread.siteId !== siteId) {
        Object.assign(unread, { siteId, count: 0 });
    }
    unread.loadedAt = Date.now();
    const version = ++unread.version;
    try {
        const result = await api(`/sites/${siteId}/submissions`, { query: { status: 'unread' } });
        // A newer count (from the Messages screen) wins over this answer.
        if (unread.version === version) {
            setUnreadCount(siteId, result.unread_count ?? result.total ?? 0);
        }
    } catch {
        // The count is only a hint: without it the sidebar shows no number.
    }
}

/** Keeps the sidebar's number in step with what the Messages screen just read or did. */
export function setUnreadCount(siteId, count) {
    Object.assign(session.unread, { siteId, count: Math.max(0, count), loadedAt: Date.now(), version: session.unread.version + 1 });
}

/** owner | editor | viewer | null. Super admins act as owners everywhere. */
export function roleIn(siteId) {
    if (!session.user) {
        return null;
    }
    if (session.user.is_super_admin) {
        return 'owner';
    }
    return session.user.sites.find((s) => s.id === siteId)?.role ?? null;
}

const abilities = { owner: ['view', 'edit', 'manage'], editor: ['view', 'edit'], viewer: ['view'] };

export function can(siteId, ability) {
    return abilities[roleIn(siteId)]?.includes(ability) ?? false;
}

let noticeTimer;
/** A short message in the corner, for 4 seconds (or `duration` ms, for a longer one that matters). */
export function notify(message, kind = 'ok', duration = 4000) {
    session.notice = { message, kind };
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => (session.notice = null), duration);
}

/** Fields whose values fit in a table cell. */
export const LISTABLE = ['text', 'number', 'select', 'date', 'datetime', 'boolean', 'email', 'url'];

/** A readable title for an entry: its first text field, else its slug. */
export function entryTitle(entry, fields) {
    const first = fields.find((f) => f.type === 'text');
    return (first && entry.data?.[first.handle]) || entry.slug || '(sem título)';
}

export function formatDate(value) {
    if (!value) {
        return '—';
    }
    return new Intl.DateTimeFormat('pt-PT', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
}

export const STATUS_LABELS = { draft: 'Rascunho', published: 'Publicado', archived: 'Arquivado' };
/** The same for a page (a página): "Publicada", as the Páginas filters say. */
export const PAGE_STATUS_LABELS = { draft: 'Rascunho', published: 'Publicada', archived: 'Arquivada' };
