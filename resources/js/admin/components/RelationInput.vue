<template>
    <div class="flex flex-col gap-2">
        <p v-if="!target" class="text-[13px] text-danger">A coleção «{{ field.options?.collection }}» já não existe.</p>
        <template v-else-if="multiple">
            <div class="flex flex-wrap gap-1.5">
                <span v-for="id in ids" :key="id" class="inline-flex items-center gap-1.5 rounded-ui border border-line bg-[#fafaf8] py-1 pr-1 pl-2.5 text-[13px]">
                    {{ labelFor(id) }}
                    <button type="button" class="rounded px-1 text-muted hover:text-danger" :aria-label="`Remover ${labelFor(id)}`" @click="remove(id)">×</button>
                </span>
            </div>
            <select class="input" :aria-label="`Adicionar a ${field.label}`" @change="add($event)">
                <option value="">+ Adicionar {{ target.name.toLowerCase() }}…</option>
                <option v-for="entry in options.filter((o) => !ids.includes(o.id))" :key="entry.id" :value="entry.id">{{ entryTitle(entry, target.fields) }}</option>
            </select>
        </template>
        <select v-else class="input" :value="modelValue ?? ''" :aria-label="field.label" @change="emit('update:modelValue', $event.target.value || null)">
            <option value="">— Nenhum —</option>
            <option v-for="entry in options" :key="entry.id" :value="entry.id">{{ entryTitle(entry, target.fields) }}</option>
        </select>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { api } from '../api';
import { entryTitle, session } from '../session';

const props = defineProps({
    field: { type: Object, required: true },
    modelValue: { type: [String, Array], default: null },
    siteId: { type: String, required: true },
});
const emit = defineEmits(['update:modelValue']);

const options = ref([]);
const multiple = computed(() => !!props.field.options?.multiple);
const target = computed(() => session.collections.find((c) => c.handle === props.field.options?.collection));
const ids = computed(() => (Array.isArray(props.modelValue) ? props.modelValue : []));

function labelFor(id) {
    const entry = options.value.find((o) => o.id === id);
    return entry ? entryTitle(entry, target.value.fields) : id.slice(0, 8) + '…';
}

function add(event) {
    if (event.target.value) {
        emit('update:modelValue', [...ids.value, event.target.value]);
    }
    event.target.value = '';
}

function remove(id) {
    emit('update:modelValue', ids.value.filter((x) => x !== id));
}

onMounted(async () => {
    if (target.value) {
        options.value = (await api(`/sites/${props.siteId}/collections/${target.value.id}/entries`, { query: { per_page: 100 } })).data;
    }
});
</script>
