<template>
    <AppShell>
        <template #crumbs>
            <span>Site</span><Icon name="chevronRight" :size="12" class="text-faint" /><span class="text-ink">Menus</span>
        </template>
        <template #actions>
            <template v-if="canEdit">
                <span v-if="dirty" class="text-xs text-muted">Alterações por gravar</span>
                <button type="button" class="btn btn-primary" :disabled="busy || !dirty" @click="save">Gravar menu</button>
            </template>
        </template>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-1">
                <h1 class="text-[22px] font-semibold tracking-[-0.01em]">Menus</h1>
                <p v-if="canEdit" class="text-[13px] text-muted">As ligações do topo e do rodapé do site. Use as setas para ordenar e crie submenus de um nível.</p>
                <p v-else class="text-[13px] text-muted">As ligações do topo e do rodapé do site. Pode vê-las, mas só editores e owners as mudam.</p>
            </div>
            <div v-if="menus.length" role="group" aria-label="Menu" class="flex rounded-ui bg-hover p-0.5">
                <button
                    v-for="m in menus"
                    :key="m.id"
                    type="button"
                    class="h-7 rounded-[4px] px-3 text-[13px] transition-colors pointer-coarse:h-11 max-md:text-[14px]"
                    :class="menu?.id === m.id ? 'bg-surface font-medium shadow-[0_1px_2px_rgb(0_0_0/0.1)]' : 'text-muted hover:text-ink'"
                    :aria-pressed="menu?.id === m.id"
                    @click="switchMenu(m)"
                >
                    {{ m.name }}
                </button>
            </div>
        </div>

        <p v-if="loadError" class="text-[13px] text-danger" role="alert">Não foi possível carregar os menus: {{ loadError }}</p>

        <div v-else-if="loaded && !menus.length" class="card flex flex-col items-start gap-3 p-6">
            <h2 class="text-[14px] font-semibold">Ainda não há menus</h2>
            <p class="text-[13px] text-muted">O site mostra dois menus: o do topo e o do rodapé. Crie-os para começar a juntar ligações.</p>
            <button v-if="canEdit" type="button" class="btn btn-primary" :disabled="busy" @click="createLayoutMenus">Criar os menus do topo e do rodapé</button>
        </div>

        <div v-if="menu" class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
            <div class="flex flex-col gap-2">
                <ol class="overflow-hidden rounded-sheet border border-line">
                    <li
                        v-for="(row, index) in rows"
                        :key="row.item.id"
                        class="flex min-h-11 cursor-pointer flex-wrap items-center gap-x-2 gap-y-1 border-b border-line py-1.5 pr-2 text-[13.5px] transition-colors last:border-b-0 max-md:text-[15px]"
                        :class="row.item.id === selectedId ? 'bg-accent-soft' : 'hover:bg-subtle'"
                        :style="{ paddingLeft: `${14 + row.depth * 26}px` }"
                        @click="selectedId = row.item.id"
                    >
                        <Icon :name="row.depth ? 'corner' : row.item.type === 'url' ? 'globe' : 'pages'" :size="14" class="text-faint" />
                        <span class="font-medium">{{ row.item.label || 'Sem nome' }}</span>
                        <span class="min-w-0 truncate font-mono text-xs text-muted max-md:order-last max-md:basis-full max-md:pl-[22px]">{{ target(row.item) }}</span>
                        <Icon v-if="row.item.open_in_new_tab" name="external" :size="13" class="text-faint" />
                        <span v-if="canEdit" class="ml-auto flex shrink-0">
                            <button type="button" class="btn btn-ghost btn-icon h-7 w-7 text-muted" title="Subir" :aria-label="`Subir «${row.item.label || 'Sem nome'}»`" :disabled="!canMove(row.item, -1)" @click.stop="move(row.item, -1)"><Icon name="arrowUp" :size="14" /></button>
                            <button type="button" class="btn btn-ghost btn-icon h-7 w-7 text-muted" title="Descer" :aria-label="`Descer «${row.item.label || 'Sem nome'}»`" :disabled="!canMove(row.item, 1)" @click.stop="move(row.item, 1)"><Icon name="arrowDown" :size="14" /></button>
                            <button type="button" class="btn btn-ghost h-7 px-2 text-xs text-muted" :disabled="!row.depth && index === 0" @click.stop="toggleNest(row)">{{ row.depth ? 'Tirar do submenu' : 'Pôr em submenu' }}</button>
                        </span>
                    </li>
                    <li v-if="!rows.length" class="px-4 py-10 text-center text-[13px] text-muted">Este menu ainda não tem ligações.</li>
                </ol>
                <button v-if="canEdit" type="button" class="btn self-start border-dashed text-muted" @click="addItem"><Icon name="plus" :size="14" /> Adicionar ligação</button>
            </div>

            <aside v-if="selected" class="card flex flex-col gap-4 p-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-[14px] font-semibold">Ligação</h2>
                    <button v-if="canEdit" type="button" class="btn btn-ghost btn-danger h-7 px-2 text-xs" @click="removeItem(selected)">Remover</button>
                </div>
                <fieldset :disabled="!canEdit" class="flex min-w-0 flex-col gap-4">
                    <label class="label">Texto<input v-model="selected.label" class="input" /></label>
                    <div class="flex rounded-ui bg-hover p-0.5 text-[13px]">
                        <button v-for="t in TYPES" :key="t.value" type="button" class="h-7 flex-1 rounded-[4px] pointer-coarse:h-11" :class="selected.type === t.value ? 'bg-surface font-medium shadow-[0_1px_2px_rgb(0_0_0/0.1)]' : 'text-muted'" @click="selected.type = t.value">{{ t.label }}</button>
                    </div>
                    <label v-if="selected.type === 'page'" class="label">
                        Página
                        <select v-model="selected.page_id" class="input">
                            <option v-for="p in pages" :key="p.id" :value="p.id">{{ p.path }} · {{ p.title }}</option>
                        </select>
                    </label>
                    <label v-else class="label">Endereço<input v-model="selected.url" class="input font-mono text-[13px]" placeholder="https:// ou /caminho" /></label>
                    <label class="flex items-center gap-2 text-[13px]"><input v-model="selected.open_in_new_tab" type="checkbox" class="size-4 accent-accent" /> Abrir num separador novo</label>
                </fieldset>
            </aside>
            <p v-else class="hidden text-[13px] text-muted lg:block">Escolha uma ligação para a {{ canEdit ? 'editar' : 'ver' }}.</p>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AppShell from '../components/AppShell.vue';
import Icon from '../components/ui/Icon.vue';
import { newBlockId } from '../page-builder/editorState';
import { createMenu, listMenus, listPages, saveMenu } from '../page-builder/pagesApi';
import { can, notify } from '../session';

const TYPES = [
    { value: 'page', label: 'Página do site' },
    { value: 'url', label: 'Endereço' },
];

/** The menus the site's layout shows (App\Support\SiteContent::LAYOUT_MENUS). */
const LAYOUT_MENUS = [
    { handle: 'topo', name: 'Menu do topo' },
    { handle: 'rodape', name: 'Menu do rodapé' },
];

const route = useRoute();
const siteId = computed(() => route.params.siteId);
const canEdit = computed(() => can(siteId.value, 'edit'));

const menus = ref([]);
const pages = ref([]);
const menu = ref(null);
const savedJson = ref('');
const selectedId = ref(null);
const busy = ref(false);
const loaded = ref(false);
const loadError = ref(null);

const dirty = computed(() => menu.value && JSON.stringify(menu.value.items) !== savedJson.value);
const selected = computed(() => menu.value?.items.find((i) => i.id === selectedId.value) ?? null);

const siblings = (parentId) => menu.value.items.filter((i) => i.parent_id === parentId).sort((a, b) => a.sort_order - b.sort_order);

/** Items in display order, children right after their parent. One level of submenu. */
const rows = computed(() => {
    if (!menu.value) {
        return [];
    }
    return siblings(null).flatMap((item) => [{ item, depth: 0 }, ...siblings(item.id).map((child) => ({ item: child, depth: 1 }))]);
});

function target(item) {
    return item.type === 'page' ? (pages.value.find((p) => p.id === item.page_id)?.path ?? '') : item.url;
}

function renumber(parentId) {
    siblings(parentId).forEach((item, i) => (item.sort_order = i));
}

function canMove(item, delta) {
    const list = siblings(item.parent_id);
    const index = list.indexOf(item);
    return index + delta >= 0 && index + delta < list.length;
}

function move(item, delta) {
    const list = siblings(item.parent_id);
    const index = list.indexOf(item);
    const other = list[index + delta];
    [item.sort_order, other.sort_order] = [other.sort_order, item.sort_order];
}

/** Moves an item under the top-level item above it, or back to the top level. */
function toggleNest(row) {
    const item = row.item;
    if (row.depth) {
        const parent = menu.value.items.find((i) => i.id === item.parent_id);
        siblings(null).filter((i) => i.sort_order > parent.sort_order).forEach((i) => i.sort_order++);
        item.parent_id = null;
        item.sort_order = parent.sort_order + 1;
        renumber(parent.id);
        renumber(null);
        return;
    }
    const top = siblings(null);
    const above = top[top.indexOf(item) - 1];
    if (!above || siblings(item.id).length) {
        return;
    }
    item.parent_id = above.id;
    item.sort_order = siblings(above.id).length;
    renumber(null);
}

function addItem() {
    const item = { id: `new-${newBlockId()}`, parent_id: null, label: 'Nova ligação', type: 'page', page_id: pages.value[0]?.id ?? null, url: null, open_in_new_tab: false, sort_order: siblings(null).length };
    menu.value.items.push(item);
    selectedId.value = item.id;
}

/** Removes an item with every item below it, at any depth. */
function removeItem(item) {
    const removed = new Set([item.id]);
    let grew = true;
    while (grew) {
        grew = false;
        for (const i of menu.value.items) {
            if (i.parent_id && removed.has(i.parent_id) && !removed.has(i.id)) {
                removed.add(i.id);
                grew = true;
            }
        }
    }
    menu.value.items = menu.value.items.filter((i) => !removed.has(i.id));
    renumber(null);
    selectedId.value = null;
}

function switchMenu(m) {
    if (dirty.value && !window.confirm('Há alterações por gravar neste menu. Mudar mesmo assim?')) {
        return;
    }
    menu.value = m;
    savedJson.value = JSON.stringify(m.items);
    selectedId.value = null;
}

async function save() {
    busy.value = true;
    try {
        const selectedRow = rows.value.findIndex((row) => row.item.id === selectedId.value);
        const saved = await saveMenu(siteId.value, menu.value);
        // New items come back with their real ids: keep those, so the next save updates them.
        menus.value = menus.value.map((m) => (m.id === saved.id ? saved : m));
        menu.value = saved;
        savedJson.value = JSON.stringify(saved.items);
        selectedId.value = selectedRow >= 0 ? (rows.value[selectedRow]?.item.id ?? null) : null;
        notify('Menu gravado.');
    } catch (e) {
        notify(e.message, 'error');
    } finally {
        busy.value = false;
    }
}

async function load() {
    loaded.value = false;
    loadError.value = null;
    try {
        [menus.value, pages.value] = await Promise.all([listMenus(siteId.value), listPages(siteId.value)]);
        loaded.value = true;
    } catch (e) {
        loadError.value = e.message;
        return;
    }
    if (menus.value.length) {
        // ?menu=rodape (from Aparência) opens that menu.
        switchMenu(menus.value.find((m) => m.handle === route.query.menu) ?? menus.value[0]);
    }
}

async function createLayoutMenus() {
    busy.value = true;
    try {
        for (const layoutMenu of LAYOUT_MENUS) {
            menus.value.push(await createMenu(siteId.value, { ...layoutMenu, items: [] }));
        }
        notify('Menus criados.');
    } catch (e) {
        notify(e.message, 'error');
    } finally {
        busy.value = false;
        if (menus.value.length) {
            switchMenu(menus.value[0]);
        }
    }
}

watch(siteId, (id) => id && load(), { immediate: true });
</script>
