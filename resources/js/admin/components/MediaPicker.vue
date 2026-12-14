<template>
    <div class="flex flex-col gap-2">
        <div v-if="selected.length" class="flex flex-wrap gap-2">
            <div v-for="item in selected" :key="item.id" class="flex min-w-0 items-center gap-3 rounded-ui border border-line p-2">
                <MediaThumb :media="item" :alt="item.alt || ''" class="h-16 w-24 shrink-0 rounded-[3px]" @duration="durations[item.id] = $event" />
                <span class="flex min-w-0 flex-col gap-1">
                    <span class="max-w-56 truncate font-mono text-xs">{{ item.filename }}</span>
                    <span class="handle">{{ details(item) }}</span>
                    <button type="button" class="self-start text-xs text-danger hover:underline pointer-coarse:min-h-11" @click="removeItem(item.id)">Remover</button>
                </span>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="btn" @click="openLibrary">{{ selected.length && !multiple ? 'Trocar' : multiple ? 'Escolher ficheiros' : accept === 'video' ? 'Escolher vídeo' : 'Escolher ficheiro' }}</button>
        </div>
        <p v-if="accept === 'video'" class="hint">MP4 ou WebM, até 20 MB.</p>

        <!-- Full screen on a phone (below 640 px). -->
        <dialog
            ref="dialog"
            class="m-auto w-[min(900px,calc(100vw-32px))] rounded-ui border border-line bg-surface p-0 text-ink backdrop:bg-scrim open:flex open:flex-col max-sm:m-0 max-sm:h-dvh max-sm:max-h-none max-sm:w-full max-sm:max-w-none max-sm:rounded-none max-sm:border-0"
            :aria-labelledby="titleId"
            @close="open = false"
        >
            <div class="flex shrink-0 items-center justify-between gap-3 border-b border-line px-5 py-3 max-sm:px-4 max-sm:py-2">
                <h2 :id="titleId" class="font-semibold">{{ ACCEPTS[accept]?.title ?? 'Ficheiros' }}</h2>
                <div class="flex items-center gap-2">
                    <label class="btn cursor-pointer">
                        {{ uploading ? 'A enviar…' : 'Enviar ficheiro' }}
                        <input type="file" class="sr-only" :accept="ACCEPTS[accept]?.input" @change="upload" />
                    </label>
                    <button type="button" class="btn" @click="dialog.close()">Fechar</button>
                </div>
            </div>
            <p v-if="uploadError" class="px-5 pt-3 text-sm text-danger">{{ uploadError }}</p>
            <div class="grid max-h-[60vh] grid-cols-[repeat(auto-fill,minmax(140px,1fr))] gap-3 overflow-y-auto p-5 max-sm:max-h-none max-sm:min-h-0 max-sm:flex-1 max-sm:grid-cols-2 max-sm:content-start max-sm:p-4">
                <div v-for="item in library" :key="item.id" class="relative">
                    <button
                        type="button"
                        class="flex w-full flex-col gap-1.5 rounded-ui border p-1.5 text-left"
                        :class="modelIds.includes(item.id) ? 'border-accent bg-accent-soft' : 'border-line hover:border-ink'"
                        :aria-pressed="modelIds.includes(item.id)"
                        @click="choose(item)"
                    >
                        <MediaThumb :media="item" :alt="item.alt || ''" class="aspect-[4/3] w-full rounded-[3px]" />
                        <span class="truncate font-mono text-[11px]">{{ item.filename }}</span>
                    </button>
                    <MenuButton
                        class="absolute top-2.5 right-2.5"
                        :label="`Ações de «${item.filename}»`"
                        :items="libraryActions(item)"
                        button-class="h-7 w-7 bg-surface/90 shadow-[0_0_0_1px_var(--color-line)] hover:bg-surface"
                        :icon-size="14"
                    />
                </div>
                <p v-if="!library.length" class="col-span-full py-8 text-center text-muted">{{ ACCEPTS[accept]?.empty ?? 'Ainda não há ficheiros. Envie o primeiro.' }}</p>
            </div>
        </dialog>

        <MediaUsageDialog v-if="usageOf" :site-id="siteId" :media="usageOf" new-tab @close="usageOf = null" />
        <MediaDeleteDialog v-if="deleting" :site-id="siteId" :media="deleting" new-tab @close="deleting = null" @deleted="removed" />
    </div>
</template>

<script setup>
import { computed, ref, useId, watch } from 'vue';
import { api } from '../api';
import { can, notify } from '../session';
import { duration, fileSize } from '../text';
import MediaDeleteDialog from './MediaDeleteDialog.vue';
import MediaThumb from './MediaThumb.vue';
import MediaUsageDialog from './MediaUsageDialog.vue';
import MenuButton from './ui/MenuButton.vue';

const props = defineProps({
    modelValue: { type: [String, Array], default: null },
    siteId: { type: String, required: true },
    multiple: { type: Boolean, default: false },
    /** image | video | any (the field's options.accept). */
    accept: { type: String, default: 'any' },
});

/** What each accept value lists, lets the file input pick and calls itself. */
const ACCEPTS = {
    image: { type: 'image', input: 'image/*', title: 'Imagens', empty: 'Ainda não há imagens. Envie a primeira.', refused: 'Este campo só aceita imagens.' },
    video: { type: 'video', input: 'video/mp4,video/webm', title: 'Vídeos', empty: 'Ainda não há vídeos. Envie o primeiro (MP4 ou WebM).', refused: 'Este campo só aceita vídeos MP4 ou WebM.' },
};
const emit = defineEmits(['update:modelValue']);
const titleId = `media-picker-${useId()}`;

const dialog = ref(null);
const open = ref(false);
const library = ref([]);
const known = ref({});
const uploading = ref(false);
const uploadError = ref('');
const usageOf = ref(null);
const deleting = ref(null);

const modelIds = computed(() => (Array.isArray(props.modelValue) ? props.modelValue : props.modelValue ? [props.modelValue] : []));
const selected = computed(() => modelIds.value.map((id) => known.value[id]).filter(Boolean));

const extension = (item) => item.filename.split('.').pop().toUpperCase();
/** Video lengths in seconds, as their thumbnails load them. */
const durations = ref({});

/** "2400×1350" for an image, "MP4 · 9,8 MB · 0:18" for a video, "PDF · 1,2 MB" for the rest. */
function details(item) {
    if (item.width) {
        return `${item.width}×${item.height}`;
    }
    const length = durations.value[item.id];
    return [extension(item), item.size ? fileSize(item.size) : null, Number.isFinite(length) ? duration(length) : null].filter(Boolean).join(' · ');
}

/** True when the file is of the kind this field accepts. */
function fits(item) {
    const type = ACCEPTS[props.accept]?.type;
    return !type || (item.mime_type ?? '').startsWith(`${type}/`);
}

function remember(items) {
    for (const item of items) {
        known.value[item.id] = item;
    }
}

watch(modelIds, async (ids) => {
    const missing = ids.filter((id) => !known.value[id]);
    if (missing.length) {
        remember((await api(`/sites/${props.siteId}/media`, { query: { ids: missing.join(',') } })).data);
    }
}, { immediate: true });

async function openLibrary() {
    open.value = true;
    dialog.value.showModal();
    const result = await api(`/sites/${props.siteId}/media`, { query: { type: ACCEPTS[props.accept]?.type } });
    library.value = result.data;
    remember(result.data);
}

function choose(item) {
    if (props.multiple) {
        const ids = modelIds.value.includes(item.id) ? modelIds.value.filter((id) => id !== item.id) : [...modelIds.value, item.id];
        emit('update:modelValue', ids);
    } else {
        emit('update:modelValue', item.id);
        dialog.value.close();
    }
}

function libraryActions(item) {
    return [
        { label: 'Onde é usado', icon: 'layers', onSelect: () => (usageOf.value = item) },
        ...(can(props.siteId, 'edit') ? [{ separator: true }, { label: 'Apagar', icon: 'trash', danger: true, onSelect: () => (deleting.value = item) }] : []),
    ];
}

/** A file deleted from the library also leaves this field, if it was chosen here. */
function removed(item) {
    library.value = library.value.filter((i) => i.id !== item.id);
    if (modelIds.value.includes(item.id)) {
        removeItem(item.id);
    }
    notify('Ficheiro apagado.');
}

function removeItem(id) {
    emit('update:modelValue', props.multiple ? modelIds.value.filter((x) => x !== id) : null);
}

async function upload(event) {
    const file = event.target.files[0];
    if (!file) {
        return;
    }
    uploading.value = true;
    uploadError.value = '';
    try {
        const form = new FormData();
        form.append('file', file);
        const item = await api(`/sites/${props.siteId}/media`, { method: 'POST', body: form });
        // The file input only suggests the kind of file: one of another kind stays in Ficheiros, out of this field.
        if (!fits(item)) {
            uploadError.value = `${ACCEPTS[props.accept].refused} «${item.filename}» ficou em Ficheiros.`;
            return;
        }
        library.value.unshift(item);
        remember([item]);
        choose(item);
    } catch (e) {
        uploadError.value = e.field('file') || e.message;
    } finally {
        uploading.value = false;
        event.target.value = '';
    }
}
</script>
