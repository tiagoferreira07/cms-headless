<template>
    <div class="flex min-w-0 items-center gap-3">
        <MediaThumb :media="media" class="h-12 w-16 shrink-0 rounded-[3px]" />
        <span class="min-w-0 truncate font-mono text-xs" :title="media.filename">{{ media.filename }}</span>
    </div>
</template>

<script setup>
import MediaThumb from './MediaThumb.vue';

/** A file's thumbnail and name, at the top of the file dialogs. */
defineProps({ media: { type: Object, required: true } });
</script>
