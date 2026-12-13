<template>
    <AppShell>
        <template #crumbs>
            <span>Conteúdo</span><span class="text-faint">/</span><span class="text-ink">{{ collection?.name }}</span>
        </template>
        <template #actions>
            <RouterLink v-if="can(siteId, 'manage') && collection" :to="{ name: 'collection.edit', params: { siteId, collectionId } }" class="btn">Editar coleção</RouterLink>
            <RouterLink v-if="can(siteId, 'edit')" :to="{ name: 'entry.new', params: { siteId, collectionId } }" class="btn btn-primary">Novo registo</RouterLink>
        </template>

        <template v-if="collection">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div class="flex flex-col gap-1">
                    <h1 class="text-2xl font-semibold tracking-tight">{{ collection.name }}</h1>
                    <span class="text-muted">
                        {{ page.total ?? '…' }} registos · API <span class="font-mono text-xs text-ink">GET /api/v1/content/{{ collection.handle }}</span>
                    </span>
                </div>
                <div role="group" aria-label="Estado" class="flex overflow-hidden rounded-ui border border-control bg-surface">
                    <button
                        v-for="tab in tabs"
                        :key="tab.value"
                        type="button"
                        class="border-l border-line px-3 py-2 text-[13px] first:border-l-0 pointer-coarse:min-h-11"
                        :class="status === tab.value ? 'bg-ink text-on-ink' : 'hover:bg-hover'"
                        :aria-pressed="status === tab.value"
                        @click="setStatus(tab.value)"
                    >
                        {{ tab.label }}
                    </button>
                </div>
            </div>

            <label class="flex items-center gap-2 rounded-ui border border-control bg-surface px-3">
                <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-muted"><circle cx="11" cy="11" r="7" /><path d="M20 20l-4-4" /></svg>
                <span class="sr-only">Pesquisar</span>
                <input v-model="q" type="search" enterkeyhint="search" placeholder="Pesquisar no conteúdo ou slug" class="flex-1 bg-transparent py-2.5 text-sm outline-none pointer-coarse:min-h-11" />
            </label>

            <div class="card overflow-x-auto">
                <table class="table-cards w-full border-collapse text-sm md:min-w-[720px]">
                    <thead>
                        <tr>
                            <th class="th">{{ titleField?.label ?? 'Registo' }}</th>
                            <th v-for="f in columns" :key="f.handle" class="th">{{ f.label }}</th>
                            <th class="th">Estado</th>
                            <th class="th">Alterado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="entry in entries" :key="entry.id" class="hover:bg-subtle">
                            <td class="td">
                                <RouterLink :to="{ name: 'entry.edit', params: { siteId, collectionId, entryId: entry.id } }" class="flex flex-col gap-0.5 pointer-coarse:min-h-11 pointer-coarse:justify-center">
                                    <span class="font-medium">{{ entryTitle(entry, collection.fields) }}</span>
                                    <span v-if="entry.slug" class="handle">/{{ entry.slug }}</span>
                                </RouterLink>
                            </td>
                            <td v-for="f in columns" :key="f.handle" class="td">
                                <span class="card-label">{{ f.label }}: </span>
                                <span v-if="f.type === 'select'" class="tag">{{ cell(entry, f) }}</span>
                                <span v-else :class="f.type === 'number' ? 'font-mono text-[13px]' : ''">{{ cell(entry, f) }}</span>
                            </td>
                            <td class="td"><StatusDot :entry="entry" /></td>
                            <td class="td text-muted">{{ formatDate(entry.updated_at) }}</td>
                        </tr>
                        <tr v-if="!loading && !entries.length">
                            <td :colspan="columns.length + 3" class="td py-10 text-center text-muted">
                                {{ q || status ? 'Nenhum registo encontrado.' : 'Ainda não há registos nesta coleção.' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex items-center justify-between text-[13px] text-muted">
                <span v-if="page.total">{{ page.from }}–{{ page.to }} de {{ page.total }}</span>
                <span class="flex gap-2">
                    <button type="button" class="btn" :disabled="page.current_page <= 1" @click="go(page.current_page - 1)">Anterior</button>
                    <button type="button" class="btn" :disabled="page.current_page >= page.last_page" @click="go(page.current_page + 1)">Seguinte</button>
                </span>
            </div>
        </template>
    </AppShell>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api';
import AppShell from '../components/AppShell.vue';
import StatusDot from '../components/StatusDot.vue';
import { can, entryTitle, formatDate, LISTABLE, loadCollections } from '../session';

const route = useRoute();
const router = useRouter();
const siteId = computed(() => route.params.siteId);
const collectionId = computed(() => route.params.collectionId);

const collection = ref(null);
const entries = ref([]);
const page = ref({});
const loading = ref(false);
const status = ref('');
const q = ref('');

const tabs = [
    { value: '', label: 'Todos' },
    { value: 'published', label: 'Publicados' },
    { value: 'draft', label: 'Rascunhos' },
    { value: 'archived', label: 'Arquivados' },
];

const titleField = computed(() => collection.value?.fields.find((f) => f.type === 'text'));
const columns = computed(() => (collection.value?.fields ?? []).filter((f) => f !== titleField.value && LISTABLE.includes(f.type)).slice(0, 3));

function cell(entry, field) {
    const value = entry.data?.[field.handle];
    if (value === null || value === undefined || value === '') {
        return '—';
    }
    if (field.type === 'boolean') {
        return value ? 'Sim' : 'Não';
    }
    return Array.isArray(value) ? value.join(', ') : value;
}

async function load(pageNumber = 1) {
    loading.value = true;
    try {
        const result = await api(`/sites/${siteId.value}/collections/${collectionId.value}/entries`, {
            query: { status: status.value, q: q.value, page: pageNumber },
        });
        entries.value = result.data;
        page.value = result;
    } finally {
        loading.value = false;
    }
}

async function open() {
    const collections = await loadCollections(siteId.value);
    collection.value = collections.find((c) => c.id === collectionId.value) ?? (await api(`/sites/${siteId.value}/collections/${collectionId.value}`));

    // A singleton has one entry: go straight to it.
    if (collection.value.kind === 'singleton') {
        const result = await api(`/sites/${siteId.value}/collections/${collectionId.value}/entries`);
        const first = result.data[0];
        return router.replace(first
            ? { name: 'entry.edit', params: { siteId: siteId.value, collectionId: collectionId.value, entryId: first.id } }
            : { name: 'entry.new', params: { siteId: siteId.value, collectionId: collectionId.value } });
    }
    status.value = '';
    q.value = '';
    await load();
}

function setStatus(value) {
    status.value = value;
    load();
}

function go(pageNumber) {
    load(pageNumber);
}

let searchTimer;
watch(q, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => load(), 300);
});

watch(collectionId, (id) => id && open(), { immediate: true });
</script>
