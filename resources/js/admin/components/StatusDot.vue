<template>
    <span class="inline-flex items-center gap-1.5 text-[13px]">
        <span class="size-[7px] rounded-full" :class="color"></span>
        {{ label }}
    </span>
</template>

<script setup>
import { computed } from 'vue';
import { STATUS_LABELS } from '../session';

const props = defineProps({ entry: { type: Object, required: true } });

const scheduled = computed(() => props.entry.status === 'published' && props.entry.published_at && new Date(props.entry.published_at) > new Date());
const label = computed(() => (scheduled.value ? 'Agendado' : STATUS_LABELS[props.entry.status]));
const color = computed(() => {
    if (scheduled.value) {
        return 'bg-accent';
    }
    return { published: 'bg-ok', draft: 'bg-[#8a8a84]', archived: 'bg-line' }[props.entry.status];
});
</script>
