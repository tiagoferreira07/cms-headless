<template>
    <Modal ref="modal" :title="inUse ? 'Este ficheiro está em uso' : now ? 'Apagar já' : 'Apagar ficheiro'" @close="$emit('close')" @submit="remove">
        <MediaSummary :media="media" />
        <template v-if="inUse">
            <p class="text-[13px]">
                <template v-if="usage.length === 1">É usado no lugar abaixo. Se o apagar, deixa de aparecer lá.</template>
                <template v-else-if="usage.length">É usado nos {{ usage.length }} lugares abaixo. Se o apagar, deixa de aparecer em todos.</template>
                <template v-else>{{ inUseMessage }}</template>
            </p>
            <MediaUsageList v-if="usage.length" :site-id="siteId" :usage="usage" :new-tab="newTab" />
        </template>
        <p v-else class="text-[13px]">O ficheiro sai da biblioteca e deixa de poder ser escolhido.</p>
        <p v-if="now" class="text-[13px] text-muted">
            Sai também do disco agora e deixa de abrir no seu endereço. Não passa pelo Caixote, por isso não pode ser reposto.
        </p>
        <p v-else class="text-[13px] text-muted">
            Fica no
            <RouterLink
                :to="{ name: 'trash', params: { siteId } }"
                :target="newTab ? '_blank' : undefined"
                class="text-ink underline decoration-control underline-offset-4 hover:decoration-ink"
            >Caixote</RouterLink>, de onde o pode repor.
        </p>
        <ErrorText :message="error" />
        <template #footer>
            <button type="button" class="btn" @click="modal?.close()">Cancelar</button>
            <button type="submit" class="btn btn-danger" :disabled="busy">{{ buttonLabel }}</button>
        </template>
    </Modal>
</template>

<script setup>
import { computed, ref } from 'vue';
import { api } from '../api';
import ErrorText from './ErrorText.vue';
import MediaSummary from './MediaSummary.vue';
import MediaUsageList from './MediaUsageList.vue';
import Modal from './ui/Modal.vue';

/**
 * Asks before deleting a file. When the API answers 409 (the file is used),
 * the same dialog lists where and offers "Apagar mesmo assim" (?force=1).
 * With now ("Apagar já", only who manages the site) the file skips the trash
 * and leaves the disk at once (?purge=1).
 * Mount it with v-if; it emits deleted (with the file) and close.
 */
const props = defineProps({
    siteId: { type: String, required: true },
    media: { type: Object, required: true },
    newTab: { type: Boolean, default: false },
    now: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'deleted']);

const modal = ref(null);
const inUse = ref(false);
const inUseMessage = ref('');
const usage = ref([]);
const busy = ref(false);
const error = ref(null);
const buttonLabel = computed(() => {
    const label = props.now ? 'Apagar já' : 'Apagar';
    return inUse.value ? `${label} mesmo assim` : label;
});

async function remove() {
    busy.value = true;
    error.value = null;
    try {
        const query = { ...(inUse.value ? { force: 1 } : {}), ...(props.now ? { purge: 1 } : {}) };
        await api(`/sites/${props.siteId}/media/${props.media.id}`, { method: 'DELETE', query });
        emit('deleted', props.media);
        modal.value?.close();
    } catch (e) {
        if (e.status === 409 && !inUse.value) {
            inUse.value = true;
            inUseMessage.value = e.message;
            usage.value = Array.isArray(e.body.usage) ? e.body.usage : [];
        } else {
            error.value = e.message;
        }
    } finally {
        busy.value = false;
    }
}
</script>
