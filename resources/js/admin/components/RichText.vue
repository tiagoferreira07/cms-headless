<template>
    <div class="rounded-ui border border-control bg-surface focus-within:border-accent focus-within:ring-2 focus-within:ring-accent/15">
        <div v-if="!readonly" class="flex flex-wrap gap-0.5 border-b border-line bg-subtle p-1.5" role="toolbar" :aria-label="`Formatação de ${label}`">
            <button v-for="tool in tools" :key="tool.label" type="button" class="rounded-ui px-2.5 py-1.5 text-[13px] hover:bg-hover pointer-coarse:min-h-11 pointer-coarse:min-w-11" :class="tool.class" :aria-label="tool.label" @mousedown.prevent="run(tool)">
                {{ tool.text }}
            </button>
        </div>
        <div
            ref="editor"
            :contenteditable="readonly ? undefined : 'true'"
            role="textbox"
            aria-multiline="true"
            :aria-readonly="readonly ? 'true' : undefined"
            :tabindex="readonly ? 0 : undefined"
            :aria-label="label"
            class="rich min-h-32 px-3.5 py-3 text-sm leading-relaxed outline-none"
            @input="emit('update:modelValue', editor.innerHTML)"
        ></div>
    </div>
</template>

<script setup>
import { inject, onMounted, ref, watch } from 'vue';
import { FIELDS_READONLY } from '../fieldTypes';

const props = defineProps({ modelValue: { type: String, default: '' }, label: { type: String, default: '' } });
const emit = defineEmits(['update:modelValue']);
const editor = ref(null);
/** Set by the screen (a viewer): the text can be read and selected, not changed. */
const readonly = inject(FIELDS_READONLY, ref(false));

const tools = [
    { label: 'Negrito', text: 'B', class: 'font-bold', command: 'bold' },
    { label: 'Itálico', text: 'I', class: 'italic', command: 'italic' },
    { label: 'Título', text: 'H2', command: 'formatBlock', value: 'h2' },
    { label: 'Parágrafo', text: '¶', command: 'formatBlock', value: 'p' },
    { label: 'Lista', text: '• Lista', command: 'insertUnorderedList' },
    { label: 'Link', text: 'Link', command: 'createLink', ask: true },
    { label: 'Limpar formatação', text: 'Limpar', command: 'removeFormat' },
];

/** The server cleans the HTML again on save, so this only needs to be convenient. */
function run(tool) {
    const value = tool.ask ? prompt('Endereço do link (https://…)') : tool.value;
    if (tool.ask && !value) {
        return;
    }
    document.execCommand(tool.command, false, value);
    emit('update:modelValue', editor.value.innerHTML);
}

onMounted(() => (editor.value.innerHTML = props.modelValue || ''));

// Only overwrite when the value changes from outside (e.g. restoring a version), so the cursor does not jump.
watch(() => props.modelValue, (value) => {
    if (editor.value && value !== editor.value.innerHTML) {
        editor.value.innerHTML = value || '';
    }
});
</script>

<style scoped>
.rich :deep(h2) { font-size: 1.15rem; font-weight: 600; margin: 0.6em 0 0.3em; }
.rich :deep(p) { margin: 0 0 0.6em; }
.rich :deep(ul) { list-style: disc; padding-left: 1.4em; margin: 0 0 0.6em; }
.rich :deep(a) { color: var(--color-accent); text-decoration: underline; }
</style>
