<template>
    <AppShell>
        <template #crumbs><span class="text-ink">Media</span></template>
        <template #actions>
            <label v-if="canEdit" class="btn btn-primary cursor-pointer">
                {{ uploading ? `A enviar ${uploading}…` : 'Enviar ficheiros' }}
                <input type="file" multiple class="sr-only" @change="upload" />
            </label>
        </template>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-1">
                <h1 class="text-2xl font-semibold tracking-tight">Media</h1>
                <span class="text-muted">Imagens e ficheiros deste site. Máx. 10 MB por ficheiro. SVG não é aceite.</span>
            </div>
            <div role="group" aria-label="Tipo" class="flex overflow-hidden rounded-ui border border-control bg-surface">
                <button v-for="tab in tabs" :key="tab.value" type="button" class="border-l border-line px-3 py-2 text-[13px] first:border-l-0" :class="type === tab.value ? 'bg-ink text-on-ink' : 'hover:bg-hover'" :aria-pressed="type === tab.value" @click="setType(tab.value)">{{ tab.label }}</button>
            </div>
        </div>

        <p v-for="message in uploadErrors" :key="message" class="text-sm text-danger" role="alert">{{ message }}</p>

        <div class="grid grid-cols-[repeat(auto-fill,minmax(180px,1fr))] gap-3">
            <figure v-for="item in items" :key="item.id" class="card flex flex-col gap-2 p-2">
                <a :href="item.url" target="_blank" rel="noopener" class="block">
                    <img v-if="item.mime_type.startsWith('image/')" :src="item.url" :alt="item.alt || ''" class="aspect-[4/3] w-full rounded-[3px] bg-hover object-cover" loading="lazy" />
                    <span v-else class="flex aspect-[4/3] w-full items-center justify-center rounded-[3px] bg-hover font-mono text-xs text-muted">{{ item.filename.split('.').pop().toUpperCase() }}</span>
                </a>
                <figcaption class="flex flex-col gap-1.5 px-0.5">
                    <span class="truncate font-mono text-[11px]" :title="item.filename">{{ item.filename }}</span>
                    <span class="handle">{{ size(item.size) }}<template v-if="item.width"> · {{ item.width }}×{{ item.height }}</template></span>
                    <label class="flex flex-col gap-1 text-xs text-muted">
                        Texto alternativo
                        <input :value="item.alt" class="input px-2 py-1.5 text-[13px]" :disabled="!canEdit" placeholder="Descreve a imagem" @change="saveAlt(item, $event.target.value)" />
                    </label>
                    <button v-if="canEdit" type="button" class="self-start text-xs text-danger hover:underline" @click="remove(item)">Apagar</button>
                </figcaption>
            </figure>
        </div>
        <p v-if="!loading && !items.length" class="card p-10 text-center text-muted">Ainda não há ficheiros.</p>
        <button v-if="page.current_page < page.last_page" type="button" class="btn self-center" @click="load(page.current_page + 1)">Carregar mais</button>
    </AppShell>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api } from '../api';
import AppShell from '../components/AppShell.vue';
import { can, notify } from '../session';

const route = useRoute();
const siteId = computed(() => route.params.siteId);
const canEdit = computed(() => can(siteId.value, 'edit'));
const items = ref([]);
const page = ref({});
const type = ref('');
const loading = ref(false);
const uploading = ref(0);
const uploadErrors = ref([]);

const tabs = [{ value: '', label: 'Todos' }, { value: 'image', label: 'Imagens' }, { value: 'other', label: 'Outros' }];

function size(bytes) {
    return bytes > 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

async function load(pageNumber = 1) {
    loading.value = true;
    try {
        const result = await api(`/sites/${siteId.value}/media`, { query: { type: type.value, page: pageNumber } });
        items.value = pageNumber === 1 ? result.data : [...items.value, ...result.data];
        page.value = result;
    } finally {
        loading.value = false;
    }
}

function setType(value) {
    type.value = value;
    load();
}

async function upload(event) {
    const files = [...event.target.files];
    uploadErrors.value = [];
    uploading.value = files.length;
    for (const file of files) {
        try {
            const form = new FormData();
            form.append('file', file);
            items.value.unshift(await api(`/sites/${siteId.value}/media`, { method: 'POST', body: form }));
        } catch (e) {
            uploadErrors.value.push(`${file.name}: ${e.field('file') || e.message}`);
        }
        uploading.value--;
    }
    event.target.value = '';
}

async function saveAlt(item, alt) {
    Object.assign(item, await api(`/sites/${siteId.value}/media/${item.id}`, { method: 'PATCH', body: { alt: alt || null } }));
    notify('Texto alternativo guardado.');
}

async function remove(item) {
    if (!confirm(`Apagar ${item.filename}? Os registos que o usam ficam sem este ficheiro.`)) {
        return;
    }
    await api(`/sites/${siteId.value}/media/${item.id}`, { method: 'DELETE' });
    items.value = items.value.filter((i) => i.id !== item.id);
}

watch(siteId, () => load(), { immediate: true });
</script>
