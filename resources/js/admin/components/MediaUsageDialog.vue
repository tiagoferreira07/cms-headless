<template>
    <Modal ref="modal" title="Onde é usado" @close="$emit('close')">
        <MediaSummary :media="media" />
        <p v-if="loading" class="text-[13px] text-muted">A procurar…</p>
        <p v-else-if="error" class="text-[13px] text-danger" role="alert">Não foi possível saber onde é usado: {{ error }}</p>
        <p v-else-if="!usage.length" class="text-[13px] text-muted">Não é usado em nenhuma página, registo ou definição do site.</p>
        <MediaUsageList v-else :site-id="siteId" :usage="usage" :new-tab="newTab" />
        <template #footer>
            <button type="button" class="btn" @click="modal?.close()">Fechar</button>
        </template>
    </Modal>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { api } from '../api';
import MediaSummary from './MediaSummary.vue';
import MediaUsageList from './MediaUsageList.vue';
import Modal from './ui/Modal.vue';

/** "Onde é usado": the pages, entries and site settings that use a file. Mount it with v-if. */
const props = defineProps({
    siteId: { type: String, required: true },
    media: { type: Object, required: true },
    newTab: { type: Boolean, default: false },
});
defineEmits(['close']);

const modal = ref(null);
const usage = ref([]);
const loading = ref(true);
const error = ref(null);

onMounted(async () => {
    try {
        usage.value = (await api(`/sites/${props.siteId}/media/${props.media.id}/usage`)).data ?? [];
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
});
</script>
