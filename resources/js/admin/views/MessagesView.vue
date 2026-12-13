<template>
    <AppShell>
        <template #crumbs>
            <span>Conteúdo</span><Icon name="chevronRight" :size="12" class="text-faint" /><span class="text-ink">Mensagens</span>
        </template>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-1">
                <h1 class="text-[22px] font-semibold tracking-[-0.01em]">Mensagens</h1>
                <p class="text-[13px] text-muted">O que os visitantes enviam pelo formulário de contacto do site.</p>
            </div>
            <div role="group" aria-label="Mostrar" class="flex rounded-ui bg-hover p-0.5">
                <button
                    v-for="tab in FILTERS"
                    :key="tab.value"
                    type="button"
                    class="h-7 rounded-[4px] px-3 text-[13px] transition-colors pointer-coarse:h-11 max-md:text-[14px]"
                    :class="filter === tab.value ? 'bg-surface font-medium shadow-[0_1px_2px_rgb(0_0_0/0.1)]' : 'text-muted hover:text-ink'"
                    :aria-pressed="filter === tab.value"
                    @click="setFilter(tab.value)"
                >
                    {{ tab.label }}<span v-if="tab.value === 'unread'" class="ml-1.5 font-mono text-[11px] text-faint">{{ unreadCount }}</span>
                </button>
            </div>
        </div>

        <p v-if="loadError" class="text-[13px] text-danger" role="alert">Não foi possível carregar as mensagens: {{ loadError }}</p>

        <div v-else class="grid items-start gap-5 lg:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
            <section aria-label="Lista de mensagens" class="flex min-w-0 flex-col gap-3" :class="selected ? 'max-lg:hidden' : ''">
                <ol class="overflow-hidden rounded-sheet border border-line">
                    <li v-for="item in items" :key="item.id" class="border-b border-line last:border-b-0">
                        <button
                            type="button"
                            class="flex w-full flex-col gap-1 px-4 py-3 text-left transition-colors"
                            :class="item.id === selectedId ? 'bg-accent-soft' : 'hover:bg-subtle'"
                            :aria-current="item.id === selectedId ? 'true' : undefined"
                            @click="open(item)"
                        >
                            <span class="flex items-center gap-2">
                                <span class="size-[7px] shrink-0 rounded-full" :class="item.read_at ? '' : 'bg-ink'"></span>
                                <span v-if="!item.read_at" class="sr-only">Por ler:</span>
                                <span class="flex-1 truncate text-[13.5px]" :class="item.read_at ? '' : 'font-semibold'">{{ nameOf(item) }}</span>
                                <time class="shrink-0 text-xs text-muted" :datetime="item.created_at">{{ shortDate(item.created_at) }}</time>
                            </span>
                            <span class="truncate pl-[15px] text-[13px] text-muted">{{ excerpt(item) }}</span>
                        </button>
                    </li>
                    <li v-if="!items.length" class="px-4 py-12 text-center text-[13px] text-muted">
                        <template v-if="loading">A carregar…</template>
                        <template v-else-if="filter === 'unread'">Não há mensagens por ler.</template>
                        <template v-else>Ainda não chegou nenhuma mensagem.</template>
                    </li>
                </ol>
                <button v-if="hasMore" type="button" class="btn self-center" :disabled="loading" @click="loadMore">Mostrar mais</button>
            </section>

            <article v-if="selected" class="card flex min-w-0 flex-col lg:sticky lg:top-4 lg:max-h-[calc(100vh-2rem)] lg:overflow-y-auto" aria-labelledby="message-title">
                <header class="flex flex-col gap-3 border-b border-line px-5 py-4">
                    <button type="button" class="btn btn-ghost -ml-2 self-start px-2 text-muted lg:hidden" @click="selectedId = null">
                        <Icon name="arrowLeft" :size="14" /> Mensagens
                    </button>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex min-w-0 flex-col gap-1">
                            <h2 id="message-title" class="text-[17px] font-semibold tracking-[-0.01em] break-words">{{ nameOf(selected) }}</h2>
                            <a
                                v-if="emailOf(selected)"
                                :href="`mailto:${emailOf(selected)}`"
                                class="self-start text-[13px] break-all underline decoration-control underline-offset-4 hover:decoration-ink"
                            >{{ emailOf(selected) }}</a>
                            <span class="text-xs text-muted">
                                {{ formLabel(selected.form) }} · <time :datetime="selected.created_at">{{ longDate(selected.created_at) }}</time>
                            </span>
                        </div>
                        <div class="flex items-center gap-1">
                            <a v-if="emailOf(selected)" :href="`mailto:${emailOf(selected)}`" class="btn btn-primary">Responder</a>
                            <MenuButton v-if="canEdit" label="Ações da mensagem" :items="actions" />
                        </div>
                    </div>
                </header>
                <div class="flex flex-col gap-5 px-5 py-5">
                    <p class="text-[14px] leading-relaxed break-words whitespace-pre-wrap">{{ selected.data?.message || 'Mensagem sem texto.' }}</p>
                    <dl v-if="extraFields(selected).length" class="grid gap-x-6 gap-y-2 border-t border-line pt-4 text-[13px] sm:grid-cols-[160px_minmax(0,1fr)]">
                        <template v-for="[key, value] in extraFields(selected)" :key="key">
                            <dt class="font-mono text-xs text-muted sm:pt-px">{{ key }}</dt>
                            <dd class="break-words whitespace-pre-wrap">{{ value }}</dd>
                        </template>
                    </dl>
                </div>
            </article>
            <p v-else-if="items.length" class="hidden h-40 items-center justify-center rounded-sheet border border-dashed border-line text-[13px] text-muted lg:sticky lg:top-4 lg:flex">
                Escolha uma mensagem para a ler.
            </p>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api } from '../api';
import AppShell from '../components/AppShell.vue';
import Icon from '../components/ui/Icon.vue';
import MenuButton from '../components/ui/MenuButton.vue';
import { can, notify, session, setUnreadCount } from '../session';

const FILTERS = [
    { value: 'all', label: 'Todas' },
    { value: 'unread', label: 'Por ler' },
];

/** Names of the site's forms (form_submissions.form). */
const FORMS = { contacto: 'Formulário de contacto' };

/** Fields every message has; anything else a form sends is listed under the message. */
const MAIN_FIELDS = ['name', 'email', 'message'];

const route = useRoute();
const siteId = computed(() => route.params.siteId);
const canEdit = computed(() => can(siteId.value, 'edit'));
const unreadCount = computed(() => (session.unread.siteId === siteId.value ? session.unread.count : 0));

const filter = ref('all');
const items = ref([]);
const total = ref(0);
const perPage = ref(0);
const loading = ref(false);
const loadError = ref(null);
const selectedId = ref(null);
const busy = ref(false);
const marking = new Set();
let request = 0;

const selected = computed(() => items.value.find((i) => i.id === selectedId.value) ?? null);

/**
 * Messages the server still lists under this filter. One read here leaves the
 * "Por ler" list on the server but stays on screen, so the next page is worked
 * out from this number, not from the pages already loaded.
 */
const matching = computed(() => (filter.value === 'unread' ? items.value.filter((i) => !i.read_at).length : items.value.length));
const hasMore = computed(() => matching.value < total.value);

const actions = computed(() => [
    selected.value?.read_at
        ? { label: 'Marcar como por ler', icon: 'inbox', disabled: busy.value, onSelect: () => markUnread(selected.value) }
        : { label: 'Marcar como lida', icon: 'check', disabled: busy.value, onSelect: () => setRead(selected.value, true) },
    { separator: true },
    { label: 'Apagar', icon: 'trash', danger: true, disabled: busy.value, onSelect: () => remove(selected.value) },
]);

function nameOf(item) {
    return String(item.data?.name ?? '').trim() || emailOf(item) || 'Sem nome';
}

function emailOf(item) {
    return String(item.data?.email ?? '').trim();
}

function excerpt(item) {
    return String(item.data?.message ?? '').replace(/\s+/g, ' ').trim() || 'Sem texto.';
}

function formLabel(form) {
    return FORMS[form] ?? form;
}

function extraFields(item) {
    return Object.entries(item.data ?? {})
        .filter(([key, value]) => !MAIN_FIELDS.includes(key) && value !== null && value !== '')
        .map(([key, value]) => [key, typeof value === 'object' ? JSON.stringify(value) : String(value)]);
}

/** Today: the time. This year: day and month. Before: the full date. */
function shortDate(value) {
    const date = new Date(value);
    const now = new Date();
    if (date.toDateString() === now.toDateString()) {
        return new Intl.DateTimeFormat('pt-PT', { timeStyle: 'short' }).format(date);
    }
    const options = date.getFullYear() === now.getFullYear() ? { day: 'numeric', month: 'short' } : { dateStyle: 'short' };
    return new Intl.DateTimeFormat('pt-PT', options).format(date);
}

function longDate(value) {
    return new Intl.DateTimeFormat('pt-PT', { dateStyle: 'long', timeStyle: 'short' }).format(new Date(value));
}

function newestFirst(list) {
    return list.sort((a, b) => new Date(b.created_at) - new Date(a.created_at) || b.id - a.id);
}

async function fetchPage(pageNumber) {
    const result = await api(`/sites/${siteId.value}/submissions`, { query: { status: filter.value, page: pageNumber } });
    total.value = result.total;
    perPage.value = result.per_page;
    const unread = result.unread_count ?? (filter.value === 'unread' ? result.total : null);
    if (unread !== null) {
        setUnreadCount(siteId.value, unread);
    }
    return result.data;
}

async function load() {
    const current = ++request;
    loading.value = true;
    loadError.value = null;
    try {
        const data = await fetchPage(1);
        if (current === request) {
            items.value = data;
        }
    } catch (e) {
        if (current === request) {
            loadError.value = e.message;
        }
    } finally {
        if (current === request) {
            loading.value = false;
        }
    }
}

async function loadMore() {
    const current = request;
    loading.value = true;
    try {
        const data = await fetchPage(Math.floor(matching.value / (perPage.value || 1)) + 1);
        if (current === request) {
            const known = new Set(items.value.map((i) => i.id));
            items.value = newestFirst([...items.value, ...data.filter((i) => !known.has(i.id))]);
        }
    } catch (e) {
        notify(e.message, 'error');
    } finally {
        if (current === request) {
            loading.value = false;
        }
    }
}

function setFilter(value) {
    if (filter.value !== value) {
        filter.value = value;
        items.value = [];
        load();
    }
}

/** Opening a message marks it as read (viewers only read: they cannot change it). */
function open(item) {
    selectedId.value = item.id;
    if (!item.read_at && canEdit.value) {
        setRead(item, true);
    }
}

async function setRead(item, read) {
    if (marking.has(item.id) || !item.read_at === !read) {
        return false;
    }
    marking.add(item.id);
    busy.value = true;
    try {
        const saved = await api(`/sites/${siteId.value}/submissions/${item.id}`, { method: 'PATCH', body: { read } });
        Object.assign(item, saved ?? { read_at: read ? new Date().toISOString() : null });
    } catch (e) {
        notify(e.message, 'error');
        return false;
    } finally {
        marking.delete(item.id);
        busy.value = false;
    }
    const change = read ? -1 : 1;
    setUnreadCount(siteId.value, unreadCount.value + change);
    if (filter.value === 'unread') {
        total.value += change;
    }
    return true;
}

async function markUnread(item) {
    if (await setRead(item, false)) {
        selectedId.value = null;
        notify('Mensagem marcada como por ler.');
    }
}

async function remove(item) {
    if (!window.confirm(`Apagar a mensagem de ${nameOf(item)}? Não é possível recuperá-la.`)) {
        return;
    }
    busy.value = true;
    try {
        await api(`/sites/${siteId.value}/submissions/${item.id}`, { method: 'DELETE' });
    } catch (e) {
        notify(e.message, 'error');
        return;
    } finally {
        busy.value = false;
    }
    items.value = items.value.filter((i) => i.id !== item.id);
    if (filter.value === 'all' || !item.read_at) {
        total.value -= 1;
    }
    if (!item.read_at) {
        setUnreadCount(siteId.value, unreadCount.value - 1);
    }
    if (selectedId.value === item.id) {
        selectedId.value = null;
    }
    notify('Mensagem apagada.');
}

watch(
    siteId,
    (id) => {
        if (id) {
            selectedId.value = null;
            items.value = [];
            load();
        }
    },
    { immediate: true },
);
</script>
