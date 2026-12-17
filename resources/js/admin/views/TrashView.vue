<template>
    <AppShell>
        <template #crumbs>
            <span>Conteúdo</span><Icon name="chevronRight" :size="12" class="text-faint" /><span class="text-ink">Caixote</span>
        </template>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex max-w-xl flex-col gap-1">
                <h1 ref="heading" tabindex="-1" class="text-[22px] font-semibold tracking-[-0.01em] outline-none">Caixote</h1>
                <p class="text-[13px] text-muted">
                    Páginas, registos e ficheiros apagados. Os ficheiros saem sozinhos ao fim de {{ trashDays }} dias; as páginas e os registos ficam aqui até alguém os apagar de vez.
                </p>
            </div>
            <div v-if="canEdit" role="group" aria-label="Mostrar" class="flex rounded-ui bg-hover p-0.5 max-md:w-full">
                <button
                    v-for="tab in FILTERS"
                    :key="tab.value"
                    type="button"
                    class="h-7 rounded-[4px] px-3 text-[13px] transition-colors pointer-coarse:h-11 max-md:flex-1 max-md:px-1.5 max-md:text-[14px]"
                    :class="filter === tab.value ? 'bg-surface font-medium shadow-[0_1px_2px_rgb(0_0_0/0.1)]' : 'text-muted hover:text-ink'"
                    :aria-pressed="filter === tab.value"
                    @click="setFilter(tab.value)"
                >
                    {{ tab.label }}<span class="ml-1.5 font-mono text-[11px] text-faint max-sm:hidden">{{ countFor(tab.value) }}</span>
                </button>
            </div>
        </div>

        <p v-if="!canEdit" class="card px-4 py-10 text-center text-[13px] text-muted">O caixote é para quem edita o conteúdo do site. O seu papel neste site só permite ler.</p>

        <div v-else class="overflow-x-auto rounded-sheet border border-line" :aria-busy="loading ? 'true' : undefined">
            <table class="table-cards w-full border-collapse text-[13.5px] md:min-w-[640px]">
                <thead v-if="items.length" class="bg-subtle">
                    <tr>
                        <th class="th">Nome</th>
                        <th class="th w-[26%] max-lg:hidden">Onde estava</th>
                        <th class="th w-40">Apagado</th>
                        <th class="th w-px"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in items" :key="keyOf(item)" class="transition-colors last:[&>td]:border-b-0 hover:bg-subtle">
                        <td class="td md:py-2.5">
                            <span class="flex items-start gap-3">
                                <a
                                    v-if="item.type === 'media'"
                                    :href="item.url"
                                    target="_blank"
                                    rel="noopener"
                                    class="shrink-0 rounded-[4px]"
                                    :title="`Abrir «${item.label}» noutro separador`"
                                >
                                    <img v-if="isImage(item)" :src="item.url" alt="" loading="lazy" class="size-10 rounded-[4px] bg-hover object-cover" />
                                    <span v-else class="flex size-10 items-center justify-center rounded-[4px] bg-hover font-mono text-[10px] text-muted">{{ extensionOf(item) }}</span>
                                    <span class="sr-only">Abrir «{{ item.label }}» noutro separador</span>
                                </a>
                                <span v-else class="flex size-10 shrink-0 items-center justify-center rounded-[4px] bg-hover text-muted">
                                    <Icon :name="iconOf(item)" :size="16" />
                                </span>
                                <span class="flex min-w-0 flex-1 flex-col gap-0.5 self-center">
                                    <span class="font-medium wrap-anywhere">{{ item.label || 'Sem nome' }}</span>
                                    <span class="text-xs text-muted">{{ kindOf(item) }}</span>
                                    <!-- Below 1024 px "Onde estava" has no column: it goes here, under the name. -->
                                    <span v-if="item.type !== 'media'" class="text-xs wrap-anywhere text-muted lg:hidden">
                                        {{ locationOf(item).text }}<span v-if="locationOf(item).handle" class="font-mono" :class="locationOf(item).text ? 'ml-1.5' : ''">{{ locationOf(item).handle }}</span>
                                    </span>
                                    <span v-if="blockedBy(item)" :id="`trash-why-${item.id}`" class="mt-1 text-[12.5px] leading-snug text-warn">
                                        A página-mãe «{{ item.parent.title }}» também está no caixote. Reponha-a primeiro.
                                    </span>
                                    <span v-if="rowErrors[keyOf(item)]" role="alert" class="mt-1 text-[12.5px] leading-snug text-danger">{{ rowErrors[keyOf(item)] }}</span>
                                </span>
                            </span>
                        </td>
                        <td class="td text-[13px] wrap-anywhere max-lg:hidden" :class="item.type === 'entry' ? '' : 'text-muted'">
                            {{ locationOf(item).text }}<span v-if="locationOf(item).handle" class="handle" :class="locationOf(item).text ? 'ml-1.5' : ''">{{ locationOf(item).handle }}</span>
                        </td>
                        <!-- On a phone each line under the name lines up with it (past the 40 px thumbnail and its gap). -->
                        <td class="td text-[13px] text-muted max-md:basis-full max-md:pl-13">
                            <span class="flex flex-col gap-0.5">
                                <time :datetime="item.deleted_at" :title="formatDate(item.deleted_at)" class="whitespace-nowrap">
                                    <span class="md:hidden">{{ item.type === 'page' ? 'Apagada' : 'Apagado' }} {{ deletedAgo(item) }}</span>
                                    <span class="max-md:hidden">{{ capitalize(deletedAgo(item)) }}</span>
                                </time>
                                <time v-if="item.purge_at" :datetime="item.purge_at" class="text-xs whitespace-nowrap" :class="purgeSoon(item) ? 'text-warn' : 'text-faint'">
                                    Apagado de vez {{ purgeWhen(item) }}
                                </time>
                            </span>
                        </td>
                        <!-- On a phone the actions get a line of their own, so the name keeps the card's width. -->
                        <td class="td pr-2 pl-0 max-md:basis-full max-md:pt-1.5 max-md:pr-0 max-md:pl-13">
                            <span class="flex items-center justify-end gap-1 max-md:justify-between">
                                <button
                                    type="button"
                                    class="btn aria-disabled:cursor-not-allowed aria-disabled:opacity-45 aria-disabled:hover:bg-surface"
                                    :data-restore="keyOf(item)"
                                    :aria-label="`Repor «${item.label || 'Sem nome'}»`"
                                    :aria-disabled="blockedBy(item) || busyKey === keyOf(item) ? 'true' : undefined"
                                    :aria-describedby="blockedBy(item) ? `trash-why-${item.id}` : undefined"
                                    @click="restore(item)"
                                >
                                    <Icon name="undo" :size="14" /> {{ busyKey === keyOf(item) ? 'A repor…' : 'Repor' }}
                                </button>
                                <button
                                    v-if="canManage"
                                    type="button"
                                    class="btn btn-ghost btn-icon text-muted hover:text-danger"
                                    title="Apagar de vez"
                                    :aria-label="`Apagar de vez «${item.label || 'Sem nome'}»`"
                                    :disabled="busyKey === keyOf(item)"
                                    @click="askPurge(item)"
                                >
                                    <Icon name="trashForever" :size="15" />
                                </button>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="loadError">
                        <td colspan="4" class="td h-32 text-center text-danger" role="alert">Não foi possível abrir o caixote: {{ loadError }}</td>
                    </tr>
                    <tr v-else-if="!items.length">
                        <td colspan="4" class="td h-40 text-center text-muted">{{ loading ? 'A carregar…' : emptyText }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p v-if="canEdit && total > items.length" class="text-[13px] text-muted">
            Mostra os {{ items.length }} mais recentes de {{ total }}. Reponha ou apague alguns para ver os seguintes.
        </p>

        <Modal v-if="purging" ref="purgeModal" title="Apagar de vez" @close="purgeClosed" @submit="purge">
            <div class="flex min-w-0 items-center gap-3">
                <img v-if="isImage(purging)" :src="purging.url" alt="" class="size-12 shrink-0 rounded-[4px] bg-hover object-cover" />
                <span v-else class="flex size-12 shrink-0 items-center justify-center rounded-[4px] bg-hover text-muted">
                    <span v-if="purging.type === 'media'" class="font-mono text-[11px]">{{ extensionOf(purging) }}</span>
                    <Icon v-else :name="iconOf(purging)" :size="18" />
                </span>
                <span class="flex min-w-0 flex-col gap-0.5">
                    <span class="truncate text-[14px] font-medium">{{ purging.label || 'Sem nome' }}</span>
                    <span class="text-xs text-muted">{{ kindOf(purging) }}</span>
                </span>
            </div>
            <p class="text-[13px]">{{ PURGE_TEXT[purging.type] }} <strong class="font-semibold">Não é possível desfazer.</strong></p>
            <ErrorText :message="purgeError" />
            <template #footer>
                <button type="button" class="btn" @click="purgeModal?.close()">Cancelar</button>
                <button type="submit" class="btn btn-danger" :disabled="purgeBusy">{{ purgeBusy ? 'A apagar…' : 'Apagar de vez' }}</button>
            </template>
        </Modal>
    </AppShell>
</template>

<script setup>
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, errorMessage } from '../api';
import AppShell from '../components/AppShell.vue';
import ErrorText from '../components/ErrorText.vue';
import Icon from '../components/ui/Icon.vue';
import Modal from '../components/ui/Modal.vue';
import { can, formatDate, loadCollections, notify, PAGE_STATUS_LABELS, STATUS_LABELS } from '../session';

/**
 * The trash ("Caixote"): pages, entries and files deleted in the panel, newest first.
 * Contract: docs/api-admin-paginas.md, "Caixote". Editors and owners see it and restore;
 * "Apagar de vez" is only for those who manage the site.
 */
const FILTERS = [
    { value: '', label: 'Todos' },
    { value: 'page', label: 'Páginas' },
    { value: 'entry', label: 'Registos' },
    { value: 'media', label: 'Ficheiros' },
];

const EMPTY = {
    '': 'O caixote está vazio.',
    page: 'Não há páginas no caixote.',
    entry: 'Não há registos no caixote.',
    media: 'Não há ficheiros no caixote.',
};

const PURGE_TEXT = {
    page: 'A página e as suas versões são apagadas, e as ligações a ela nos menus saem.',
    entry: 'O registo e as suas versões são apagados, e as ligações a ele nos menus saem.',
    media: 'O ficheiro sai do disco e o seu endereço deixa de funcionar.',
};

const PURGED = { page: 'Página apagada de vez.', entry: 'Registo apagado de vez.', media: 'Ficheiro apagado de vez.' };

const route = useRoute();
const siteId = computed(() => route.params.siteId);
const canEdit = computed(() => can(siteId.value, 'edit'));
const canManage = computed(() => can(siteId.value, 'manage'));

const filter = ref('');
const items = ref([]);
const total = ref(0);
const trashDays = ref(30);
const counts = reactive({ page: 0, entry: 0, media: 0 });
const loading = ref(false);
const loadError = ref(null);
const busyKey = ref(null);
/** The server's refusal (409) under the row it belongs to, until the next try. */
const rowErrors = reactive({});
const heading = ref(null);

const purging = ref(null);
const purgeModal = ref(null);
const purgeBusy = ref(false);
const purgeError = ref(null);
let purgedKey = null;

const emptyText = computed(() => EMPTY[filter.value]);

function keyOf(item) {
    return `${item.type}:${item.id}`;
}

function countFor(value) {
    return value ? counts[value] : counts.page + counts.entry + counts.media;
}

function isImage(item) {
    return item.type === 'media' && !!item.mime_type?.startsWith('image/');
}

function extensionOf(item) {
    const name = item.label ?? '';
    return name.includes('.') ? name.split('.').pop().toUpperCase().slice(0, 4) : 'FICH';
}

function iconOf(item) {
    if (item.type === 'page') {
        return item.path === '/' ? 'home' : 'pages';
    }
    return item.type === 'entry' ? 'collection' : 'media';
}

function size(bytes) {
    return bytes > 1048576 ? `${(bytes / 1048576).toFixed(1).replace('.', ',')} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** "Página · Publicada", "Registo · Rascunho", "Ficheiro · 47 KB". */
function kindOf(item) {
    if (item.type === 'page') {
        return ['Página', PAGE_STATUS_LABELS[item.status]].filter(Boolean).join(' · ');
    }
    if (item.type === 'entry') {
        return ['Registo', STATUS_LABELS[item.status]].filter(Boolean).join(' · ');
    }
    return item.size ? `Ficheiro · ${size(item.size)}` : 'Ficheiro';
}

/** Where it was: a page's address, an entry's collection and slug, the file library. */
function locationOf(item) {
    if (item.type === 'page') {
        return { text: '', handle: item.path };
    }
    if (item.type === 'entry') {
        return { text: item.collection?.name ?? 'Coleção', handle: item.slug ? `/${item.slug}` : '' };
    }
    return { text: 'Ficheiros', handle: '' };
}

/** A sub-page whose parent is also in the trash comes back only after it. */
function blockedBy(item) {
    return item.type === 'page' && item.parent?.in_trash ? item.parent : null;
}

function startOfDay(value) {
    const date = new Date(value);
    date.setHours(0, 0, 0, 0);
    return date;
}

/** Whole days between two dates, counted by the calendar (yesterday at 23:00 is "ontem"). */
function daysBetween(from, to) {
    return Math.round((startOfDay(to) - startOfDay(from)) / 86400000);
}

const relative = new Intl.RelativeTimeFormat('pt-PT', { numeric: 'auto' });
const dayMonth = new Intl.DateTimeFormat('pt-PT', { day: '2-digit', month: '2-digit' });

/** "hoje", "ontem", "há 3 dias". */
function deletedAgo(item) {
    return relative.format(-Math.max(0, daysBetween(item.deleted_at, new Date())), 'day');
}

function capitalize(text) {
    return text.charAt(0).toUpperCase() + text.slice(1);
}

/**
 * cms:media-purge runs at midnight and takes the files whose purge_at has passed: a file is there all of
 * that day, and gone the next morning. A date already past means the job has not run yet: it goes tonight.
 */
function purgeWhen(item) {
    return daysBetween(new Date(), item.purge_at) <= 0 ? 'esta noite' : `a ${dayMonth.format(new Date(item.purge_at))}`;
}

function purgeSoon(item) {
    return daysBetween(new Date(), item.purge_at) <= 3;
}

let request = 0;

async function load() {
    const current = ++request;
    loading.value = true;
    loadError.value = null;
    try {
        const result = await api(`/sites/${siteId.value}/trash`, { query: { type: filter.value } });
        if (current !== request) {
            return; // another filter was chosen meanwhile: its answer wins
        }
        items.value = result.data;
        total.value = result.meta?.total ?? result.data.length;
        trashDays.value = result.meta?.media_trash_days ?? trashDays.value;
        Object.assign(counts, { page: 0, entry: 0, media: 0 }, result.meta?.counts ?? {});
    } catch (e) {
        if (current === request) {
            loadError.value = errorMessage(e);
        }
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
        clearRowErrors();
        load();
    }
}

function clearRowErrors() {
    for (const key of Object.keys(rowErrors)) {
        delete rowErrors[key];
    }
}

/**
 * Takes a row out of the list and of the counts, and keeps the keyboard in the list:
 * on the next row's "Repor", or the one before, or the heading when the list is empty.
 */
async function removeRow(item) {
    const key = keyOf(item);
    const index = items.value.findIndex((i) => keyOf(i) === key);
    if (index !== -1) {
        items.value.splice(index, 1);
    }
    delete rowErrors[key];
    counts[item.type] = Math.max(0, counts[item.type] - 1);
    total.value = Math.max(0, total.value - 1);

    await nextTick();
    const next = items.value[Math.min(Math.max(index, 0), items.value.length - 1)];
    const target = next ? document.querySelector(`[data-restore="${keyOf(next)}"]`) : null;
    (target ?? heading.value)?.focus();
}

async function restore(item) {
    if (blockedBy(item) || busyKey.value) {
        return;
    }
    const key = keyOf(item);
    busyKey.value = key;
    delete rowErrors[key];
    try {
        const result = await api(`/sites/${siteId.value}/trash/${item.type}/${item.id}/restore`, { method: 'POST' });
        if (item.type === 'page') {
            // Its sub-pages in the trash can come back now.
            for (const row of items.value) {
                if (row.type === 'page' && row.parent?.id === item.id) {
                    row.parent.in_trash = false;
                }
            }
        }
        if (item.type === 'entry') {
            loadCollections(siteId.value, true); // the entry counts in the sidebar
        }
        // The message says the new address when the old one was taken: leave it up longer.
        notify(result?.message || 'Reposto.', 'ok', result?.address ? 9000 : undefined);
        await removeRow(item);
    } catch (e) {
        if (e.status === 404) {
            // Restored or deleted for good meanwhile, maybe in another tab.
            notify(errorMessage(e), 'error');
            load();
        } else {
            rowErrors[key] = errorMessage(e);
        }
    } finally {
        busyKey.value = null;
    }
}

function askPurge(item) {
    purgeError.value = null;
    purgedKey = null;
    purging.value = item;
}

async function purge() {
    const item = purging.value;
    if (!item || purgeBusy.value) {
        return;
    }
    purgeBusy.value = true;
    purgeError.value = null;
    try {
        await api(`/sites/${siteId.value}/trash/${item.type}/${item.id}`, { method: 'DELETE' });
        if (item.type === 'page') {
            // Its sub-pages stay in the trash without a parent, and come back at the top of the tree.
            for (const row of items.value) {
                if (row.type === 'page' && row.parent?.id === item.id) {
                    row.parent = null;
                }
            }
        }
        purgedKey = keyOf(item);
        notify(PURGED[item.type]);
        purgeModal.value?.close();
    } catch (e) {
        if (e.status === 404) {
            notify(errorMessage(e), 'error');
            purgeModal.value?.close();
            load();
        } else {
            purgeError.value = errorMessage(e);
        }
    } finally {
        purgeBusy.value = false;
    }
}

/** The row leaves after the dialog has closed, so the focus lands in the list and not where the dialog was opened. */
function purgeClosed() {
    const item = purging.value;
    purging.value = null;
    if (item && purgedKey === keyOf(item)) {
        removeRow(item);
    }
    purgedKey = null;
}

watch(
    siteId,
    (id) => {
        if (id && canEdit.value) {
            filter.value = '';
            items.value = [];
            clearRowErrors();
            load();
        }
    },
    { immediate: true },
);
</script>
