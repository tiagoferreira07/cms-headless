<template>
    <div class="flex flex-col gap-1">
        <textarea v-model="text" :rows="rows" spellcheck="false" class="input font-mono text-[13px] leading-normal" :aria-label="label" @blur="commit"></textarea>
        <p v-if="invalid" class="text-[13px] text-danger">JSON inválido: corrija-o antes de gravar.</p>
    </div>
</template>

<script setup>
import { ref, watch } from 'vue';

const props = defineProps({ modelValue: { type: [Object, Array], default: null }, label: { type: String, default: '' }, rows: { type: Number, default: 6 } });
const emit = defineEmits(['update:modelValue']);

const text = ref('');
const invalid = ref(false);

watch(() => props.modelValue, (value) => {
    text.value = value === null || value === undefined ? '' : JSON.stringify(value, null, 2);
}, { immediate: true });

function commit() {
    if (!text.value.trim()) {
        invalid.value = false;
        return emit('update:modelValue', null);
    }
    try {
        emit('update:modelValue', JSON.parse(text.value));
        invalid.value = false;
    } catch {
        invalid.value = true;
    }
}
</script>
