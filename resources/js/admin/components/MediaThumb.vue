<template>
    <img v-if="kind === 'image'" :src="thumbnailUrl" :alt="alt" class="block bg-hover object-cover" loading="lazy" />
    <span v-else-if="kind === 'video'" class="relative block overflow-hidden bg-code">
        <!-- The first frame (#t=0.1 makes Safari draw it); only the metadata loads. -->
        <video
            v-if="!failed"
            :src="`${media.url}#t=0.1`"
            class="size-full object-cover"
            preload="metadata"
            muted
            playsinline
            disablepictureinpicture
            tabindex="-1"
            aria-hidden="true"
            @loadedmetadata="emit('duration', $event.target.duration)"
            @error="failed = true"
        ></video>
        <span class="absolute inset-0 flex items-center justify-center">
            <span class="flex size-7 items-center justify-center rounded-full bg-code/60 text-white"><Icon name="play" :size="13" /></span>
        </span>
        <span class="sr-only">Vídeo</span>
    </span>
    <span v-else class="flex items-center justify-center bg-hover font-mono text-xs text-muted">{{ extension }}</span>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import Icon from './ui/Icon.vue';

/**
 * A file's thumbnail: the image, the first frame of a video (with a play mark), or the file's
 * extension. The size comes from the class the parent gives it.
 */
const props = defineProps({
    media: { type: Object, required: true },
    alt: { type: String, default: '' },
});
/** The video's length in seconds, once its metadata has loaded. */
const emit = defineEmits(['duration']);

const kind = computed(() => {
    const mime = props.media.mime_type ?? '';
    return mime.startsWith('image/') ? 'image' : mime.startsWith('video/') ? 'video' : 'other';
});
/** The smallest copy of an image (480 px wide, App\Support\ImageVariants), else the original. */
const thumbnailUrl = computed(() => props.media.variants?.[0]?.url ?? props.media.url);
const extension = computed(() => props.media.filename.split('.').pop().toUpperCase());

const failed = ref(false);
watch(
    () => props.media.url,
    () => (failed.value = false),
);
</script>
