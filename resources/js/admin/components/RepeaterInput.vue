<template>
    <div class="flex flex-col gap-1.5">
        <div v-for="(item, index) in items" :key="index" class="rounded-ui border border-line bg-surface">
            <div class="flex items-center gap-1 py-1 pr-1 pl-2">
                <button type="button" class="flex min-w-0 flex-1 items-center gap-1.5 py-1 text-left text-[13px]" :aria-expanded="open === index" @click="open = open === index ? null : index">
                    <Icon :name="open === index ? 'chevronDown' : 'chevronRight'" :size="14" class="text-muted" />
                    <span class="truncate" :class="itemLabel(item, index).empty ? 'text-faint' : ''">{{ itemLabel(item, index).text }}</span>
                </button>
                <button type="button" class="btn btn-ghost btn-icon h-6 w-6 text-muted" :disabled="index === 0" aria-label="Subir" @click="move(index, -1)"><Icon name="arrowUp" :size="13" /></button>
                <button type="button" class="btn btn-ghost btn-icon h-6 w-6 text-muted" :disabled="index === items.length - 1" aria-label="Descer" @click="move(index, 1)"><Icon name="arrowDown" :size="13" /></button>
                <button type="button" class="btn btn-ghost btn-icon btn-danger h-6 w-6" aria-label="Remover" @click="removeItem(index)"><Icon name="x" :size="13" /></button>
            </div>
            <div v-if="open === index" class="flex flex-col gap-3.5 border-t border-line px-3 pt-3 pb-3.5">
                <FieldInput
                    v-for="sub in subFields.filter((field) => isShown(field, item))"
                    :key="sub.handle"
                    :field="sub"
                    :model-value="item[sub.handle] ?? null"
                    :site-id="siteId"
                    :show-handle="false"
                    @update:model-value="updateItem(index, sub.handle, $event)"
                />
            </div>
        </div>
        <div class="flex items-center gap-3">
            <button type="button" class="btn border-dashed text-muted" :disabled="atMax" @click="addItem"><Icon name="plus" :size="14" /> Adicionar</button>
            <span v-if="max" class="text-xs text-muted">{{ items.length }} de {{ max }}</span>
        </div>
    </div>
</template>

<script setup>
import { computed, defineAsyncComponent, ref } from 'vue';
import { isShown } from '../fieldTypes';
import Icon from './ui/Icon.vue';

/** A list of items inside a block (cards, questions, testimonials), each with its own fields. */
const FieldInput = defineAsyncComponent(() => import('./FieldInput.vue'));

const props = defineProps({
    field: { type: Object, required: true },
    modelValue: { type: Array, default: null },
    siteId: { type: String, required: true },
});
const emit = defineEmits(['update:modelValue']);

const open = ref(null);
const items = computed(() => props.modelValue ?? []);
const subFields = computed(() => props.field.options?.fields ?? []);
const max = computed(() => props.field.options?.max ?? null);
const atMax = computed(() => !!max.value && items.value.length >= max.value);

function itemLabel(item, index) {
    const key = props.field.options?.item_label ?? subFields.value.find((f) => f.type === 'text')?.handle;
    const text = key && item[key];
    return text ? { text, empty: false } : { text: `Item ${index + 1}`, empty: true };
}

function set(list) {
    emit('update:modelValue', list);
}
function updateItem(index, handle, value) {
    set(items.value.map((item, i) => (i === index ? { ...item, [handle]: value } : item)));
}
function move(index, delta) {
    const list = [...items.value];
    [list[index], list[index + delta]] = [list[index + delta], list[index]];
    set(list);
    if (open.value === index) {
        open.value = index + delta;
    }
}
function removeItem(index) {
    set(items.value.filter((_, i) => i !== index));
    open.value = null;
}
function addItem() {
    set([...items.value, Object.fromEntries(subFields.value.map((f) => [f.handle, null]))]);
    open.value = items.value.length;
}
</script>
