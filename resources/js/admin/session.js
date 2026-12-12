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
export function notify(message, kind = 'ok') {
    session.notice = { message, kind };
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => (session.notice = null), 4000);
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
