<template>
    <p v-if="!siteId" class="p-8 text-muted">
        Ainda não tem acesso ao site. Peça a um administrador que o adicione como membro.
    </p>

    <AppShell v-else>
        <template #crumbs><span class="text-ink">Início</span></template>

        <div class="flex flex-col gap-1">
            <h1 class="text-[22px] font-semibold tracking-[-0.01em]">Início</h1>
            <p class="text-[13px] text-muted">Atalhos para o que mais se usa e o que mudou no site.</p>
        </div>

        <nav aria-label="Atalhos" class="grid grid-cols-2 gap-3 sm:grid-cols-[repeat(auto-fill,minmax(200px,1fr))]">
            <RouterLink
                v-for="shortcut in shortcuts"
                :key="shortcut.key"
                :to="shortcut.to"
                class="card group flex min-h-[92px] flex-col justify-between gap-3 p-4 transition-colors hover:bg-subtle"
            >
                <span class="flex items-center justify-between text-muted">
                    <Icon :name="shortcut.icon" />
                    <Icon name="chevronRight" :size="14" class="text-faint transition-transform group-hover:translate-x-0.5" />
                </span>
                <span class="flex min-w-0 flex-col gap-0.5">
                    <span class="truncate text-[14px] font-medium">{{ shortcut.label }}</span>
                    <span class="flex items-center gap-1.5 truncate text-[13px] text-muted">
                        <span v-if="shortcut.highlight" class="size-[7px] shrink-0 rounded-full bg-ink"></span>{{ shortcut.meta }}
                    </span>
                </span>
            </RouterLink>
        </nav>

        <section aria-labelledby="activity-title" class="flex flex-col gap-3">
            <h2 id="activity-title" class="text-[15px] font-semibold">Atividade recente</h2>

            <p v-if="loadError" class="text-[13px] text-danger" role="alert">Não foi possível carregar a atividade: {{ loadError }}</p>
            <p v-else-if="loading && !activity.length" class="text-[13px] text-muted">A carregar…</p>
            <p v-else-if="!activity.length" class="card px-4 py-10 text-center text-[13px] text-muted">Ainda não há atividade no site.</p>

            <div v-else class="overflow-hidden rounded-sheet border border-line">
                <section v-for="day in days" :key="day.key" :aria-label="day.label">
                    <h3 class="border-b border-line bg-subtle px-4 py-2 text-xs font-medium text-muted">{{ day.label }}</h3>
                    <ol>
                        <li v-for="line in day.lines" :key="line.item.id" class="flex items-start gap-3 border-b border-line px-4 py-2.5 text-[13.5px] last:border-b-0">
                            <span
                                class="mt-px flex size-6 shrink-0 items-center justify-center rounded-full border border-control bg-surface text-[10px] font-semibold text-muted"
                                aria-hidden="true"
                            >
                                <template v-if="line.item.user">{{ initialsOf(line.item.user.name) }}</template>
                                <Icon v-else :name="line.item.action === 'auth.failed' ? 'x' : 'clock'" :size="12" />
                            </span>
                            <p class="min-w-0 flex-1 leading-6 break-words">
                                <template v-if="line.text.actor"><span class="font-medium">{{ line.text.actor }}</span> {{ line.text.text }}</template>
                                <template v-else>{{ line.text.text }}<template v-if="line.text.label && line.text.colon">:</template></template>
                                <template v-if="line.text.label">
                                    {{ ' ' }}<RouterLink v-if="line.target?.name" :to="line.target" class="font-medium underline decoration-control underline-offset-4 hover:decoration-ink">{{ line.text.label }}</RouterLink>
                                    <button
                                        v-else-if="line.target?.entryId"
                                        type="button"
                                        class="font-medium underline decoration-control underline-offset-4 hover:decoration-ink disabled:cursor-wait"
                                        :disabled="opening === line.item.id"
                                        @click="openEntry(line.item)"
                                    >
                                        {{ line.text.label }}
                                    </button>
                                    <span v-else class="font-medium">{{ line.text.label }}</span>
                                </template>
                                <template v-if="line.text.suffix">{{ line.text.suffix }}</template>
                                <span v-if="line.text.technical" class="sr-only"> (ação sem descrição)</span>
                            </p>
                            <time class="shrink-0 pt-0.5 font-mono text-xs text-muted" :datetime="line.item.created_at" :title="formatDate(line.item.created_at)">{{ timeOf(line.item.created_at) }}</time>
                        </li>
                    </ol>
                </section>
            </div>
            <button v-if="hasMore" type="button" class="btn self-center" :disabled="loading" @click="loadMore">Mostrar mais</button>
        </section>
    </AppShell>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api';
import { activityTarget, describeActivity } from '../activity';
import AppShell from '../components/AppShell.vue';
import Icon from '../components/ui/Icon.vue';
import { listPages } from '../page-builder/pagesApi';
import { can, formatDate, loadCollections, notify, session } from '../session';

const PER_PAGE = 25;

const route = useRoute();
const router = useRouter();
const siteId = computed(() => route.params.siteId || session.sites[0]?.id || '');
const canEdit = computed(() => can(siteId.value, 'edit'));

const activity = ref([]);
const total = ref(0);
const lastPage = ref(0);
const pages = ref(null);
const mediaTotal = ref(null);
const loading = ref(false);
const loadError = ref(null);
const opening = ref(null);

const unreadCount = computed(() => (session.unread.siteId === siteId.value ? session.unread.count : 0));
const hasMore = computed(() => lastPage.value * PER_PAGE < total.value);

const shortcuts = computed(() => {
    const site = { siteId: siteId.value };
    // null: still loading; undefined: the count could not be read.
    const plural = (n, one, many) => (n === null ? '…' : n === undefined ? '' : n === 1 ? `1 ${one}` : `${n} ${many}`);
    return [
        canEdit.value
            ? { key: 'new-page', icon: 'plus', label: 'Nova página', meta: plural(pages.value && pages.value.length, 'página no site', 'páginas no site'), to: { name: 'pages', params: site, query: { nova: 1 } } }
            : { key: 'pages', icon: 'pages', label: 'Páginas', meta: plural(pages.value && pages.value.length, 'página', 'páginas'), to: { name: 'pages', params: site } },
        ...session.collections.map((c) => ({
            key: c.id,
            icon: 'collection',
            label: c.name,
            meta: c.kind === 'singleton' ? 'Conteúdo único' : plural(c.entries_count ?? 0, 'registo', 'registos'),
            to: { name: 'entries', params: { ...site, collectionId: c.id } },
        })),
        { key: 'media', icon: 'media', label: 'Ficheiros', meta: plural(mediaTotal.value, 'ficheiro', 'ficheiros'), to: { name: 'media', params: site } },
        {
            key: 'messages',
            icon: 'inbox',
            label: 'Mensagens',
            meta: unreadCount.value ? plural(unreadCount.value, 'por ler', 'por ler') : 'Nenhuma por ler',
            highlight: unreadCount.value > 0,
            to: { name: 'messages', params: site },
        },
    ];
});

const context = computed(() => ({
    siteId: siteId.value,
    pageIds: new Set((pages.value ?? []).map((p) => p.id)),
    collectionIds: new Set(session.collections.map((c) => c.id)),
    can: (ability) => can(siteId.value, ability),
    isSuperAdmin: !!session.user?.is_super_admin,
    myId: session.user?.id,
}));

/** The lines grouped by day: Hoje, Ontem, then the date. */
const days = computed(() => {
    const groups = [];
    for (const item of activity.value) {
        const key = new Date(item.created_at).toDateString();
        let group = groups.at(-1);
        if (group?.key !== key) {
            group = { key, label: dayLabel(item.created_at), lines: [] };
            groups.push(group);
        }
        group.lines.push({ item, text: describeActivity(item), target: activityTarget(item, context.value) });
    }
    return groups;
});

function dayLabel(value) {
    const date = new Date(value);
    const today = new Date();
    const yesterday = new Date(today);
    yesterday.setDate(today.getDate() - 1);
    if (date.toDateString() === today.toDateString()) {
        return 'Hoje';
    }
    if (date.toDateString() === yesterday.toDateString()) {
        return 'Ontem';
    }
    const options = { weekday: 'long', day: 'numeric', month: 'long' };
    if (date.getFullYear() !== today.getFullYear()) {
        options.year = 'numeric';
    }
    const label = new Intl.DateTimeFormat('pt-PT', options).format(date);
    return label.charAt(0).toUpperCase() + label.slice(1);
}

function timeOf(value) {
    return new Intl.DateTimeFormat('pt-PT', { timeStyle: 'short' }).format(new Date(value));
}

function initialsOf(name) {
    return (name || '?').split(' ').map((part) => part[0]).slice(0, 2).join('').toUpperCase();
}

/**
 * The log keeps an entry's id but not its collection: the entry is asked
 * from each collection (a handful) and the one that has it opens.
 */
async function openEntry(item) {
    opening.value = item.id;
    try {
        const collections = await loadCollections(siteId.value);
        const found = await Promise.any(
            collections.map((c) => api(`/sites/${siteId.value}/collections/${c.id}/entries/${item.subject_id}`).then(() => c)),
        );
        router.push({ name: 'entry.edit', params: { siteId: siteId.value, collectionId: found.id, entryId: item.subject_id } });
    } catch {
        notify('Este registo já não existe.', 'error');
    } finally {
        opening.value = null;
    }
}

async function loadActivity(pageNumber) {
    loading.value = true;
    loadError.value = null;
    try {
        const result = await api(`/sites/${siteId.value}/activity`, { query: { per_page: PER_PAGE, page: pageNumber } });
        // New lines may have arrived on top meanwhile: the next page then repeats a few.
        const known = new Set(activity.value.map((i) => i.id));
        activity.value = pageNumber === 1 ? result.data : [...activity.value, ...result.data.filter((i) => !known.has(i.id))];
        total.value = result.total;
        lastPage.value = result.current_page;
    } catch (e) {
        loadError.value = e.message;
    } finally {
        loading.value = false;
    }
}

/** The log only grows on top: lines that arrive meanwhile push the next page down, never skip it. */
function loadMore() {
    loadActivity(lastPage.value + 1);
}

async function load() {
    activity.value = [];
    lastPage.value = 0;
    pages.value = null;
    mediaTotal.value = null;
    loadActivity(1);
    listPages(siteId.value).then((list) => (pages.value = list), () => (pages.value = undefined));
    api(`/sites/${siteId.value}/media`).then((result) => (mediaTotal.value = result.total), () => (mediaTotal.value = undefined));
}

watch(siteId, (id) => id && load(), { immediate: true });
</script>
