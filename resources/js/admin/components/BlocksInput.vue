<template>
    <div class="flex flex-col gap-2">
        <div v-for="(block, index) in blocks" :key="index" class="flex flex-col gap-2 rounded-ui border border-line bg-[#fafaf8] p-3">
            <div class="flex flex-wrap items-center gap-2">
                <span class="handle">#{{ index + 1 }}</span>
                <select v-if="allowed.length" class="input w-auto py-1.5" :value="block.type" :aria-label="`Tipo do bloco ${index + 1}`" @change="update(index, { type: $event.target.value })">
                    <option v-for="type in allowed" :key="type" :value="type">{{ type }}</option>
                </select>
                <input v-else class="input w-48 py-1.5 font-mono text-[13px]" :value="block.type" :aria-label="`Tipo do bloco ${index + 1}`" @change="update(index, { type: $event.target.value })" />
                <span class="ml-auto flex gap-1">
                    <button type="button" class="btn px-2 py-1" :disabled="index === 0" aria-label="Subir" @click="move(index, -1)">↑</button>
                    <button type="button" class="btn px-2 py-1" :disabled="index === blocks.length - 1" aria-label="Descer" @click="move(index, 1)">↓</button>
                    <button type="button" class="btn btn-danger px-2 py-1" aria-label="Remover bloco" @click="removeBlock(index)">Remover</button>
                </span>
            </div>
            <JsonInput :model-value="block.data" :rows="4" :label="`Dados do bloco ${index + 1}`" @update:model-value="update(index, { data: $event ?? {} })" />
        </div>
        <button type="button" class="btn self-start border-dashed" @click="addBlock">+ Adicionar bloco</button>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import JsonInput from './JsonInput.vue';

const props = defineProps({ field: { type: Object, required: true }, modelValue: { type: Array, default: null } });
const emit = defineEmits(['update:modelValue']);

const blocks = computed(() => props.modelValue ?? []);
const allowed = computed(() => props.field.options?.blocks ?? []);

function set(list) {
    emit('update:modelValue', list);
}
function update(index, patch) {
    set(blocks.value.map((b, i) => (i === index ? { ...b, ...patch } : b)));
}
function move(index, delta) {
    const list = [...blocks.value];
    [list[index], list[index + delta]] = [list[index + delta], list[index]];
    set(list);
}
function removeBlock(index) {
    set(blocks.value.filter((_, i) => i !== index));
}
function addBlock() {
    set([...blocks.value, { type: allowed.value[0] ?? 'text', data: {} }]);
}
</script>
