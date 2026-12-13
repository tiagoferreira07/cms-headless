<template>
    <div class="flex min-w-0 items-center gap-3">
        <img v-if="isImage" :src="media.url" alt="" class="h-12 w-16 shrink-0 rounded-[3px] bg-hover object-cover" />
        <span v-else class="flex h-12 w-16 shrink-0 items-center justify-center rounded-[3px] bg-hover font-mono text-[11px] text-muted">{{ extension }}</span>
        <span class="min-w-0 truncate font-mono text-xs" :title="media.filename">{{ media.filename }}</span>
    </div>
</template>

<script setup>
import { computed } from 'vue';

/** A file's thumbnail and name, at the top of the file dialogs. */
const props = defineProps({ media: { type: Object, required: true } });

const isImage = computed(() => props.media.mime_type?.startsWith('image/'));
const extension = computed(() => props.media.filename.split('.').pop().toUpperCase());
</script>
