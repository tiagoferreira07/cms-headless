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
            <div role="group" aria-label="Estado" class="flex rounded-ui bg-hover p-0.5">
                <button
                    v-for="tab in FILTERS"
                    :key="tab.value"
                    type="button"
                    class="h-7 rounded-[4px] px-3 text-[13px] transition-colors"
                    :class="status === tab.value ? 'bg-surface font-medium shadow-[0_1px_2px_rgb(0_0_0/0.1)]' : 'text-muted hover:text-ink'"
                    :aria-pressed="status === tab.value"
                    @click="status = tab.value"
                >
                    {{ tab.label }}<span class="ml-1.5 font-mono text-[11px] text-faint">{{ countFor(tab.value) }}</span>
                </button>
            </div>
        </div>

        <div class="overflow-x-auto rounded-sheet border border-line">
            <table class="w-full min-w-[720px] border-collapse text-[13.5px]">
                <thead class="bg-subtle">
                    <tr>
                        <th class="th">Título</th>
                        <th class="th">Endereço</th>
                        <th class="th w-36">Estado</th>
                        <th class="th w-44">Alterada</th>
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
                                <RouterLink :to="{ name: 'page.edit', params: { siteId, pageId: row.page.id } }" class="font-medium group-hover:underline group-hover:decoration-line group-hover:underline-offset-4" @click.stop>
                                    {{ row.page.title }}
                                </RouterLink>
                            </span>
                        </td>
                        <td class="td font-mono text-xs text-muted">{{ row.page.path }}</td>
                        <td class="td"><StatusDot :entry="row.page" /></td>
                        <td class="td text-[13px] text-muted">{{ formatDate(row.page.updated_at) }}</td>
                    </tr>
                    <tr v-if="loadError">
                        <td colspan="4" class="td h-32 text-center text-danger" role="alert">Não foi possível carregar as páginas: {{ loadError }}</td>
                    </tr>
                    <tr v-else-if="!loading && !rows.length">
                        <td colspan="4" class="td h-32 text-center text-muted">{{ status ? 'Nenhuma página com este estado.' : 'Ainda não há páginas.' }}</td>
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
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AppShell from '../components/AppShell.vue';
import ErrorText from '../components/ErrorText.vue';
import StatusDot from '../components/StatusDot.vue';
import Icon from '../components/ui/Icon.vue';
import Modal from '../components/ui/Modal.vue';
import { createPage, listPages } from '../page-builder/pagesApi';
import { can, formatDate } from '../session';
import { slugify } from '../text';

const FILTERS = [
    { value: '', label: 'Todas' },
    { value: 'published', label: 'Publicadas' },
    { value: 'draft', label: 'Rascunhos' },
];

const route = useRoute();
const router = useRouter();
const siteId = computed(() => route.params.siteId);
const canEdit = computed(() => can(siteId.value, 'edit'));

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
</script>
