<template>
    <span class="inline-flex items-center gap-1.5 text-[13px]">
        <span class="size-[7px] shrink-0 rounded-full" :class="color" aria-hidden="true"></span>
        {{ label }}
    </span>
</template>

<script setup>
import { computed } from 'vue';
import { PAGE_STATUS_LABELS, STATUS_LABELS } from '../session';

/** A registo's or a page's state. A page says it in the feminine ("Publicada"), as the Páginas filters do. */
const props = defineProps({ entry: { type: Object, required: true }, page: { type: Boolean, default: false } });

const scheduled = computed(() => props.entry.status === 'published' && props.entry.published_at && new Date(props.entry.published_at) > new Date());
const label = computed(() => {
    if (scheduled.value) {
        return props.page ? 'Agendada' : 'Agendado';
    }
    return (props.page ? PAGE_STATUS_LABELS : STATUS_LABELS)[props.entry.status];
});
// Archived is a ring in the muted ink: it stays visible on the dark surface, where a line-coloured dot disappeared.
const color = computed(() => {
    if (scheduled.value) {
        return 'bg-accent';
    }
    return { published: 'bg-ok', draft: 'bg-faint', archived: 'border-[1.5px] border-muted' }[props.entry.status];
});
</script>
