<template>
    <AppShell>
        <template #crumbs>
            <span class="text-ink">Páginas</span>
        </template>
        <template #actions>
            <button v-if="canEdit" type="button" class="btn btn-primary" @click="creating = true"><Icon name="plus" :size="14" /> Nova página</button>
        </template>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-1">
                <h1 class="text-[22px] font-semibold tracking-[-0.01em]">Páginas</h1>
                <p class="text-[13px] text-muted">{{ pages.length }} páginas no site. Cada página é montada com componentes.</p>
            </div>
            <div role="group" aria-label="Estado" class="flex rounded-ui bg-hover p-0.5 max-md:w-full">
                <button
                    v-for="tab in FILTERS"
                    :key="tab.value"
                    type="button"
                    class="h-7 rounded-[4px] px-3 text-[13px] transition-colors pointer-coarse:h-11 max-md:flex-1 max-md:px-1.5 max-md:text-[14px]"
                    :class="status === tab.value ? 'bg-surface font-medium shadow-[0_1px_2px_rgb(0_0_0/0.1)]' : 'text-muted hover:text-ink'"
                    :aria-pressed="status === tab.value"
                    @click="status = tab.value"
                >
                    {{ tab.label }}<span class="ml-1.5 font-mono text-[11px] text-faint max-sm:hidden">{{ countFor(tab.value) }}</span>
                </button>
            </div>
        </div>

        <div class="overflow-x-auto rounded-sheet border border-line">
            <table class="table-cards w-full border-collapse text-[13.5px] md:min-w-[720px]">
                <thead class="bg-subtle">
                    <tr>
                        <th class="th">Título</th>
                        <th class="th">Endereço</th>
                        <th class="th w-36">Estado</th>
                        <th class="th w-44">Alterada</th>
                        <th v-if="canEdit" class="th w-px"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in rows"
                        :key="row.page.id"
                        class="group cursor-pointer transition-colors last:[&>td]:border-b-0 hover:bg-subtle"
                        @click="open(row.page)"
                    >
                        <td class="td">
                            <span class="flex items-center gap-2" :style="{ paddingLeft: `${row.depth * 22}px` }">
                                <Icon v-if="row.depth" name="corner" :size="14" class="text-faint" />
                                <Icon v-else :name="row.page.path === '/' ? 'home' : 'pages'" :size="15" class="text-muted" />
                                <RouterLink :to="{ name: 'page.edit', params: { siteId, pageId: row.page.id } }" class="font-medium group-hover:underline group-hover:decoration-line group-hover:underline-offset-4 pointer-coarse:flex pointer-coarse:min-h-11 pointer-coarse:items-center" @click.stop>
                                    {{ row.page.title }}
                                </RouterLink>
                            </span>
                        </td>
                        <td class="td font-mono text-xs text-muted">{{ row.page.path }}</td>
                        <td class="td">
                            <StatusDot :entry="row.page" page />
                            <span v-if="row.page.has_draft" class="block text-xs text-muted">Com alterações por publicar</span>
                        </td>
                        <td class="td text-[13px] text-muted">{{ formatDate(row.page.updated_at) }}</td>
                        <td v-if="canEdit" class="td td-actions pr-2 pl-0" @click.stop>
                            <span class="flex items-center justify-end">
                                <template v-if="!status">
                                    <button
                                        type="button"
                                        class="btn btn-ghost btn-icon h-7 w-7 text-muted"
                                        :data-move="`${row.page.id}:up`"
                                        title="Subir"
                                        :aria-label="`Subir «${row.page.title}»`"
                                        :disabled="busy || !canMove(row.page, -1)"
                                        @click="move(row.page, -1)"
                                    >
                                        <Icon name="arrowUp" :size="14" />
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-ghost btn-icon h-7 w-7 text-muted"
                                        :data-move="`${row.page.id}:down`"
                                        title="Descer"
                                        :aria-label="`Descer «${row.page.title}»`"
                                        :disabled="busy || !canMove(row.page, 1)"
                                        @click="move(row.page, 1)"
                                    >
                                        <Icon name="arrowDown" :size="14" />
                                    </button>
                                </template>
                                <MenuButton :label="`Ações de «${row.page.title}»`" :items="rowActions(row.page)" button-class="h-7 w-7" :icon-size="14" />
                            </span>
                        </td>
                    </tr>
                    <tr v-if="loadError">
                        <td :colspan="columns" class="td h-32 text-center text-danger" role="alert">Não foi possível carregar as páginas: {{ loadError }}</td>
                    </tr>
                    <tr v-else-if="!loading && !rows.length">
                        <td :colspan="columns" class="td h-32 text-center text-muted">{{ status ? 'Nenhuma página com este estado.' : 'Ainda não há páginas.' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Modal v-if="creating" ref="modal" title="Nova página" @close="creating = false" @submit="create">
            <label class="label">
                Título
                <input v-model="form.title" class="input" required autofocus placeholder="Ex.: Serviços" />
            </label>
            <label class="label">
                Dentro de
                <select v-model="form.parent_id" class="input">
                    <option :value="null">Nenhuma (primeiro nível)</option>
                    <option v-for="p in pages.filter((p) => p.path !== '/')" :key="p.id" :value="p.id">{{ p.path }} · {{ p.title }}</option>
                </select>
                <span class="hint">Endereço: <span class="font-mono">{{ newPath }}</span></span>
            </label>
            <ErrorText :message="error" />
            <template #footer>
                <button type="button" class="btn" @click="modal?.close()">Cancelar</button>
                <button type="submit" class="btn btn-primary" :disabled="busy || !form.title">Criar e abrir</button>
            </template>
        </Modal>
    </AppShell>
</template>

<script setup>
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AppShell from '../components/AppShell.vue';
import ErrorText from '../components/ErrorText.vue';
import StatusDot from '../components/StatusDot.vue';
import Icon from '../components/ui/Icon.vue';
import MenuButton from '../components/ui/MenuButton.vue';
import Modal from '../components/ui/Modal.vue';
import { createPage, deletePage, duplicatePage, isLive, listPages, makeHomePage, reorderPages } from '../page-builder/pagesApi';
import { can, formatDate, notify } from '../session';
import { slugify } from '../text';

const FILTERS = [
    { value: '', label: 'Todas' },
    { value: 'published', label: 'Publicadas' },
    { value: 'draft', label: 'Rascunhos' },
    { value: 'archived', label: 'Arquivadas' },
];

const route = useRoute();
const router = useRouter();
const siteId = computed(() => route.params.siteId);
const canEdit = computed(() => can(siteId.value, 'edit'));
const columns = computed(() => (canEdit.value ? 5 : 4));

const pages = ref([]);
const loading = ref(false);
const loadError = ref(null);
const status = ref('');
const creating = ref(false);
const modal = ref(null);
const busy = ref(false);
const error = ref(null);
const form = reactive({ title: '', parent_id: null });

const newPath = computed(() => {
    const parent = pages.value.find((p) => p.id === form.parent_id)?.path ?? '';
    return `${parent}/${slugify(form.title, '-') || '…'}`;
});

function countFor(value) {
    return value ? pages.value.filter((p) => p.status === value).length : pages.value.length;
}

/** Pages in tree order: each parent followed by its children, by sort_order. */
const rows = computed(() => {
    const byParent = new Map();
    for (const page of pages.value) {
        const key = page.parent_id ?? 'root';
        byParent.set(key, [...(byParent.get(key) ?? []), page]);
    }
    const result = [];
    const walk = (key, depth) => {
        for (const page of (byParent.get(key) ?? []).sort((a, b) => a.sort_order - b.sort_order)) {
            if (!status.value || page.status === status.value) {
                result.push({ page, depth });
            }
            walk(page.id, depth + 1);
        }
    };
    walk('root', 0);
    return result;
});

function open(page) {
    router.push({ name: 'page.edit', params: { siteId: siteId.value, pageId: page.id } });
}

function rowActions(page) {
    return [
        { label: 'Abrir', icon: 'pages', onSelect: () => open(page) },
        ...(isLive(page) ? [{ label: 'Ver no site', icon: 'external', onSelect: () => window.open(page.path, '_blank', 'noopener') }] : []),
        { label: 'Duplicar', icon: 'copy', disabled: busy.value, onSelect: () => duplicate(page) },
        ...(canEdit.value && page.path !== '/' ? [{ label: 'Tornar página inicial', icon: 'home', disabled: busy.value, onSelect: () => makeHome(page) }] : []),
        { separator: true },
        { label: 'Apagar', icon: 'trash', danger: true, disabled: busy.value, onSelect: () => remove(page) },
    ];
}

/** Pages under the same parent, in the order the list shows them. */
function siblingsOf(page) {
    return pages.value.filter((p) => p.parent_id === page.parent_id).sort((a, b) => a.sort_order - b.sort_order);
}

function canMove(page, delta) {
    const siblings = siblingsOf(page);
    const to = siblings.indexOf(page) + delta;
    return to >= 0 && to < siblings.length;
}

/** Swaps the page with the sibling above or below it, and numbers the siblings 0, 1, 2… */
async function move(page, delta) {
    const siblings = siblingsOf(page);
    const from = siblings.indexOf(page);
    const to = from + delta;
    if (to < 0 || to >= siblings.length) {
        return;
    }
    [siblings[from], siblings[to]] = [siblings[to], siblings[from]];
    const items = siblings
        .map((p, index) => ({ id: p.id, parent_id: p.parent_id, sort_order: index, changed: p.sort_order !== index }))
        .filter((item) => item.changed)
        .map(({ changed, ...item }) => item);

    busy.value = true;
    try {
        pages.value = await reorderPages(siteId.value, items);
    } catch (e) {
        notify(e.field('items') || e.message, 'error');
    } finally {
        busy.value = false;
    }

    // Keep the keyboard on the page that moved, even when its arrow is now disabled at the end of the list.
    await nextTick();
    const same = document.querySelector(`[data-move="${page.id}:${delta < 0 ? 'up' : 'down'}"]`);
    const other = document.querySelector(`[data-move="${page.id}:${delta < 0 ? 'down' : 'up'}"]`);
    (same && !same.disabled ? same : other)?.focus();
}

async function duplicate(page) {
    busy.value = true;
    try {
        const copy = await duplicatePage(siteId.value, page.id);
        notify('Página duplicada. Está em rascunho.');
        open(copy);
    } catch (e) {
        notify(e.message, 'error');
    } finally {
        busy.value = false;
    }
}

/** The page moves to "/"; the old home page gets an address from its title. Both show in the list again. */
async function makeHome(page) {
    if (pages.value.some((p) => p.parent_id === page.id)) {
        notify(`«${page.title}» tem subpáginas. Mova-as primeiro para a poder tornar a página inicial.`, 'error');
        return;
    }
    const home = pages.value.find((p) => p.path === '/');
    const old = home ? ` «${home.title}» deixa de ser a página inicial e passa a ter um endereço feito a partir do título.` : '';
    const notLive = isLive(page) ? '' : ' Esta página ainda não está publicada: até a publicar, o site mostra um aviso no endereço /.';
    if (!window.confirm(`Tornar «${page.title}» a página inicial?${old}${notLive}`)) {
        return;
    }
    busy.value = true;
    try {
        await makeHomePage(siteId.value, page.id);
    } catch (e) {
        notify(e.field?.('page') || e.field?.('slug') || e.message, 'error');
        busy.value = false;
        return;
    }
    notify(`«${page.title}» é agora a página inicial.`);
    busy.value = false;
    await load();
}

async function remove(page) {
    if (pages.value.some((p) => p.parent_id === page.id)) {
        notify(`«${page.title}» tem sub-páginas. Mova-as ou apague-as primeiro.`, 'error');
        return;
    }
    const live = isLive(page) ? ' Sai do site de imediato.' : '';
    if (!window.confirm(`Apagar a página «${page.title}»?${live} Fica no Caixote, de onde a pode repor.`)) {
        return;
    }
    busy.value = true;
    try {
        await deletePage(siteId.value, page.id);
        pages.value = pages.value.filter((p) => p.id !== page.id);
        notify('Página apagada.');
    } catch (e) {
        notify(e.field('page') || e.message, 'error');
    } finally {
        busy.value = false;
    }
}

async function create() {
    busy.value = true;
    error.value = null;
    try {
        const page = await createPage(siteId.value, { title: form.title, slug: slugify(form.title, '-'), parent_id: form.parent_id, blocks: [] });
        open(page);
    } catch (e) {
        error.value = e.field('title') || e.field('slug') || e.field('parent_id') || e.message;
    } finally {
        busy.value = false;
    }
}

async function load() {
    loading.value = true;
    loadError.value = null;
    try {
        pages.value = await listPages(siteId.value);
    } catch (e) {
        loadError.value = e.message;
    } finally {
        loading.value = false;
    }
}

watch(siteId, (id) => id && load(), { immediate: true });

/** "Nova página" on the Início screen opens here with ?nova=1: show the form, then drop the flag from the address. */
watch(
    () => route.query.nova,
    (nova) => {
        if (nova) {
            creating.value = canEdit.value;
            router.replace({ query: { ...route.query, nova: undefined } });
        }
    },
    { immediate: true },
);
</script>
