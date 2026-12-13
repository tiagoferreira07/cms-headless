<template>
    <!-- On a phone (below 640 px) it is a sheet that rises from the bottom, with full-width buttons. -->
    <dialog
        ref="dialog"
        class="m-auto max-h-[min(85dvh,720px)] w-[min(440px,calc(100vw-32px))] rounded-sheet border border-line bg-surface p-0 text-ink shadow-pop backdrop:bg-scrim open:flex open:flex-col max-sm:mx-0 max-sm:mb-0 max-sm:max-h-[92dvh] max-sm:w-full max-sm:max-w-none max-sm:rounded-b-none max-sm:border-x-0 max-sm:border-b-0"
        :aria-labelledby="titleId"
        @close="$emit('close')"
        @click.self="close"
    >
        <form method="dialog" class="flex min-h-0 flex-1 flex-col" @submit.prevent.stop="$emit('submit')">
            <div class="flex shrink-0 items-center justify-between gap-3 border-b border-line px-5 py-3.5 max-sm:py-2">
                <h2 :id="titleId" class="text-[14px] font-semibold max-sm:text-[16px]">{{ title }}</h2>
                <button type="button" class="btn btn-ghost btn-icon -mr-2 text-muted" aria-label="Fechar" @click="close"><Icon name="x" /></button>
            </div>
            <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-5 py-5">
                <slot />
            </div>
            <div class="flex shrink-0 justify-end gap-2 border-t border-line bg-subtle px-5 py-3 max-sm:pb-[max(0.75rem,env(safe-area-inset-bottom))] max-sm:[&>.btn]:flex-1">
                <slot name="footer" />
            </div>
        </form>
    </dialog>
</template>

<script setup>
import { onMounted, ref, useId } from 'vue';
import Icon from './Icon.vue';

/**
 * A centred dialog. Mount it with v-if; it opens at once and emits close.
 * Its submit stops here: a dialog opened from inside another form (a media
 * field in Definições, for example) must not submit that form too.
 */
defineProps({ title: { type: String, required: true } });
defineEmits(['close', 'submit']);

const dialog = ref(null);
const titleId = `modal-${useId()}`;

function close() {
    dialog.value?.close();
}

onMounted(() => dialog.value?.showModal());

defineExpose({ close });
</script>
