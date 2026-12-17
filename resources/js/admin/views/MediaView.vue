<template>
    <AppShell>
        <template #crumbs><span class="text-ink">Ficheiros</span></template>
        <template #actions>
            <label v-if="canEdit" class="btn btn-primary cursor-pointer">
                {{ uploading ? `A enviar ${uploading}…` : 'Enviar ficheiros' }}
                <input type="file" multiple class="sr-only" @change="upload" />
            </label>
        </template>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-1">
                <h1 class="text-2xl font-semibold tracking-tight">Ficheiros</h1>
                <span class="text-muted">Imagens, vídeos e ficheiros deste site. Máx. 20 MB por ficheiro. SVG não é aceite.</span>
            </div>
            <div role="group" aria-label="Tipo" class="flex overflow-hidden rounded-ui border border-control bg-surface">
                <button v-for="tab in tabs" :key="tab.value" type="button" class="border-l border-line px-3 py-2 text-[13px] first:border-l-0 pointer-coarse:min-h-11" :class="type === tab.value ? 'bg-ink text-on-ink' : 'hover:bg-hover'" :aria-pressed="type === tab.value" @click="setType(tab.value)">{{ tab.label }}</button>
            </div>
        </div>

        <p v-for="message in uploadErrors" :key="message" class="text-sm text-danger" role="alert">{{ message }}</p>

        <div class="grid grid-cols-[repeat(auto-fill,minmax(180px,1fr))] gap-3">
            <figure v-for="item in items" :key="item.id" class="card flex flex-col gap-2 p-2">
                <a :href="item.url" target="_blank" rel="noopener" class="block">
                    <MediaThumb :media="item" :alt="item.alt || ''" class="aspect-[4/3] w-full rounded-[3px]" />
                </a>
                <figcaption class="flex flex-col gap-1.5 px-0.5">
                    <span class="flex items-start gap-1">
                        <span class="flex min-w-0 flex-1 flex-col gap-1">
                            <span class="truncate font-mono text-[11px]" :title="item.filename">{{ item.filename }}</span>
                            <span class="handle">{{ fileSize(item.size) }}<template v-if="item.width"> · {{ item.width }}×{{ item.height }}</template></span>
                        </span>
                        <MenuButton :label="`Ações de «${item.filename}»`" :items="actions(item)" button-class="-mr-1 h-7 w-7" :icon-size="14" />
                    </span>
                    <label class="flex flex-col gap-1 text-xs text-muted">
                        Texto alternativo
                        <input :value="item.alt" class="input px-2 py-1.5 text-[13px]" :disabled="!canEdit" placeholder="Descreve a imagem" @change="saveAlt(item, $event.target.value)" />
                    </label>
                </figcaption>
            </figure>
        </div>
        <p v-if="!loading && !items.length" class="card p-10 text-center text-muted">Ainda não há ficheiros.</p>
        <button v-if="items.length < total" type="button" class="btn self-center" :disabled="loading" @click="loadMore">Carregar mais</button>

        <MediaUsageDialog v-if="usageOf" :site-id="siteId" :media="usageOf" @close="usageOf = null" />
        <MediaDeleteDialog v-if="deleting" :site-id="siteId" :media="deleting.item" :now="deleting.now" @close="deleting = null" @deleted="removed" />
    </AppShell>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api } from '../api';
import AppShell from '../components/AppShell.vue';
import MediaDeleteDialog from '../components/MediaDeleteDialog.vue';
import MediaThumb from '../components/MediaThumb.vue';
import MediaUsageDialog from '../components/MediaUsageDialog.vue';
import MenuButton from '../components/ui/MenuButton.vue';
import { can, notify } from '../session';
import { fileSize } from '../text';

const route = useRoute();
const siteId = computed(() => route.params.siteId);
const canEdit = computed(() => can(siteId.value, 'edit'));
const canManage = computed(() => can(siteId.value, 'manage'));
const items = ref([]);
const total = ref(0);
const perPage = ref(40);
const type = ref('');
const usageOf = ref(null);
const deleting = ref(null);
const loading = ref(false);
const uploading = ref(0);
const uploadErrors = ref([]);

const tabs = [
    { value: '', label: 'Todos' },
    { value: 'image', label: 'Imagens' },
    { value: 'video', label: 'Vídeos' },
    { value: 'other', label: 'Outros' },
];

let request = 0;
let sentWhileLoading = [];

async function load(pageNumber = 1) {
    const current = ++request;
    if (pageNumber === 1) {
        sentWhileLoading = [];
    }
    loading.value = true;
    try {
        const result = await api(`/sites/${siteId.value}/media`, { query: { type: type.value, page: pageNumber } });
        if (current !== request) {
            return; // another filter was chosen meanwhile: its answer wins
        }
        if (pageNumber === 1) {
            // Files sent while the list was loading may not be in the answer yet: keep them on top.
            const listed = new Set(result.data.map((i) => i.id));
            const missing = sentWhileLoading.filter((i) => !listed.has(i.id)).reverse();
            items.value = [...missing, ...result.data];
            total.value = result.total + missing.length;
        } else {
            const known = new Set(items.value.map((i) => i.id));
            items.value = [...items.value, ...result.data.filter((i) => !known.has(i.id))];
            total.value = result.total;
        }
        perPage.value = result.per_page;
    } finally {
        if (current === request) {
            loading.value = false;
        }
    }
}

/**
 * The next page is worked out from what is on screen: after files are sent
 * or deleted here, the server's pages have moved and "page + 1" would skip
 * or repeat files.
 */
function loadMore() {
    load(Math.floor(items.value.length / perPage.value) + 1);
}

function actions(item) {
    return [
        { label: 'Abrir o ficheiro', icon: 'external', onSelect: () => window.open(item.url, '_blank', 'noopener') },
        { label: 'Onde é usado', icon: 'layers', onSelect: () => (usageOf.value = item) },
        ...(canEdit.value ? [{ separator: true }, { label: 'Apagar', icon: 'trash', danger: true, onSelect: () => (deleting.value = { item, now: false }) }] : []),
        // "Apagar já": out of the disk now, without the trash (personal data). Only who manages the site.
        ...(canManage.value ? [{ label: 'Apagar já', icon: 'trashForever', danger: true, onSelect: () => (deleting.value = { item, now: true }) }] : []),
    ];
}

function removed(item) {
    const now = deleting.value?.now;
    items.value = items.value.filter((i) => i.id !== item.id);
    total.value -= 1;
    notify(now ? 'Ficheiro apagado de vez.' : 'Ficheiro apagado.');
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
            const item = await api(`/sites/${siteId.value}/media`, { method: 'POST', body: form });
            // The list may have been loaded again after the file arrived, and have it already.
            if (!items.value.some((i) => i.id === item.id)) {
                items.value.unshift(item);
                total.value += 1;
            }
            if (loading.value) {
                sentWhileLoading.push(item);
            }
        } catch (e) {
            uploadErrors.value.push(`${file.name}: ${e.field('file') || e.message}`);
        }
        uploading.value--;
    }
    event.target.value = '';
}

async function saveAlt(item, alt) {
    Object.assign(item, await api(`/sites/${siteId.value}/media/${item.id}`, { method: 'PATCH', body: { alt: alt || null } }));
    notify('Texto alternativo gravado.');
}

watch(siteId, () => load(), { immediate: true });
</script>
