<template>
    <dialog
        ref="dialog"
        class="m-auto w-[min(440px,calc(100vw-32px))] rounded-sheet border border-line bg-surface p-0 text-ink shadow-pop backdrop:bg-[rgb(20_20_22/0.28)]"
        @close="$emit('close')"
        @click.self="close"
    >
        <form method="dialog" class="flex flex-col" @submit.prevent.stop="$emit('submit')">
            <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-3.5">
                <h2 class="text-[14px] font-semibold">{{ title }}</h2>
                <button type="button" class="btn btn-ghost btn-icon -mr-2 text-muted" aria-label="Fechar" @click="close"><Icon name="x" /></button>
            </div>
            <div class="flex flex-col gap-4 px-5 py-5">
                <slot />
            </div>
            <div class="flex justify-end gap-2 border-t border-line bg-subtle px-5 py-3">
                <slot name="footer" />
            </div>
        </form>
    </dialog>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import Icon from './Icon.vue';

/**
 * A centred dialog. Mount it with v-if; it opens at once and emits close.
 * Its submit stops here: a dialog opened from inside another form (a media
 * field in Definições, for example) must not submit that form too.
 */
defineProps({ title: { type: String, required: true } });
defineEmits(['close', 'submit']);

const dialog = ref(null);

function close() {
    dialog.value?.close();
}

onMounted(() => dialog.value?.showModal());

defineExpose({ close });
</script>
