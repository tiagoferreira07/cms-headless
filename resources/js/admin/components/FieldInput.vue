<template>
    <div class="flex flex-col gap-1.5">
        <component :is="wrapsInLabel ? 'label' : 'div'" class="flex flex-col gap-1.5">
            <span class="flex items-baseline justify-between gap-2">
                <span class="text-[13px] font-medium">{{ field.label }} <span v-if="field.is_required" class="text-danger">*</span></span>
                <span v-if="showHandle" class="handle">{{ field.handle }} · {{ field.type }}</span>
            </span>
            <span v-if="hint" class="hint -mt-0.5">{{ hint }}</span>

            <input v-if="field.type === 'text'" v-model="value" type="text" class="input" :maxlength="field.options?.max ?? 255" />
            <textarea v-else-if="field.type === 'textarea'" v-model="value" rows="3" class="input leading-normal"></textarea>
            <input v-else-if="field.type === 'number'" v-model.number="value" type="number" :inputmode="field.options?.integer ? 'numeric' : 'decimal'" class="input font-mono" :min="field.options?.min" :max="field.options?.max" :step="field.options?.integer ? 1 : 'any'" />
            <input v-else-if="field.type === 'email'" v-model="value" type="email" inputmode="email" autocomplete="off" autocapitalize="off" spellcheck="false" class="input" />
            <input v-else-if="field.type === 'url'" v-model="value" type="url" inputmode="url" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="https://" class="input" />
            <input v-else-if="field.type === 'link'" v-model="value" type="text" placeholder="https://…, /contactos, #topo, mailto:" class="input" />
            <span v-else-if="field.type === 'color'" class="flex items-center gap-2">
                <input v-model="value" type="color" class="h-9 w-11 shrink-0 pointer-coarse:h-11 cursor-pointer rounded-ui border border-control bg-surface p-1" :aria-label="field.label" />
                <input v-model="value" type="text" class="input font-mono text-[13px]" maxlength="7" placeholder="#000000" />
            </span>
            <input v-else-if="field.type === 'date'" v-model="value" type="date" class="input font-mono" />
            <input v-else-if="field.type === 'datetime'" v-model="datetimeValue" type="datetime-local" class="input font-mono" />
            <span v-else-if="field.type === 'boolean'" class="flex items-center gap-2 text-sm"><input v-model="value" type="checkbox" class="size-4" /> {{ value ? 'Sim' : 'Não' }}</span>
            <template v-else-if="field.type === 'select'">
                <select v-if="!field.options?.multiple" v-model="value" class="input">
                    <option :value="null">— Nenhum —</option>
                    <option v-for="choice in field.options?.choices ?? []" :key="choice" :value="choice">{{ choice }}</option>
                </select>
                <span v-else class="flex flex-wrap gap-3">
                    <label v-for="choice in field.options?.choices ?? []" :key="choice" class="flex items-center gap-1.5 text-sm">
                        <input type="checkbox" :checked="(value ?? []).includes(choice)" @change="toggleChoice(choice)" /> {{ choice }}
                    </label>
                </span>
            </template>
        </component>

        <RichText v-if="field.type === 'richtext'" v-model="value" :label="field.label" />
        <MediaPicker v-else-if="field.type === 'media'" v-model="value" :site-id="siteId" :multiple="!!field.options?.multiple" :accept="field.options?.accept ?? 'any'" />
        <RelationInput v-else-if="field.type === 'relation'" v-model="value" :field="field" :site-id="siteId" />
        <JsonInput v-else-if="field.type === 'json'" v-model="value" :label="field.label" />
        <BlocksInput v-else-if="field.type === 'blocks'" v-model="value" :field="field" />
        <RepeaterInput v-else-if="field.type === 'repeater'" v-model="value" :field="field" :site-id="siteId" />

        <ErrorText :message="error" />
    </div>
</template>

<script setup>
import { computed } from 'vue';
import BlocksInput from './BlocksInput.vue';
import ErrorText from './ErrorText.vue';
import JsonInput from './JsonInput.vue';
import MediaPicker from './MediaPicker.vue';
import RelationInput from './RelationInput.vue';
import RepeaterInput from './RepeaterInput.vue';
import RichText from './RichText.vue';

const props = defineProps({
    field: { type: Object, required: true },
    modelValue: { type: null, default: null },
    siteId: { type: String, required: true },
    error: { type: String, default: null },
    showHandle: { type: Boolean, default: true },
    /** A line of help under the field's name. */
    hint: { type: String, default: null },
});
const emit = defineEmits(['update:modelValue']);

const SIMPLE = ['text', 'textarea', 'number', 'email', 'url', 'date', 'datetime', 'boolean', 'select', 'color', 'link'];
const wrapsInLabel = computed(() => SIMPLE.includes(props.field.type) && !(props.field.type === 'select' && props.field.options?.multiple));

const value = computed({
    get: () => props.modelValue,
    set: (v) => emit('update:modelValue', v === '' ? null : v),
});

/** datetime-local works in local time without a zone; the API stores ISO 8601. */
const datetimeValue = computed({
    get: () => {
        if (!props.modelValue) {
            return '';
        }
        const d = new Date(props.modelValue);
        return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    },
    set: (v) => emit('update:modelValue', v ? new Date(v).toISOString() : null),
});

function toggleChoice(choice) {
    const list = props.modelValue ?? [];
    emit('update:modelValue', list.includes(choice) ? list.filter((c) => c !== choice) : [...list, choice]);
}
</script>
