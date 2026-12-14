<template>
    <ol class="flex flex-col gap-px" aria-label="Blocos da página" @dragover.prevent>
        <li
            v-for="(block, index) in blocks"
            :key="block.id"
            :draggable="!readonly"
            class="group relative"
            @dragstart="onDragStart($event, block.id)"
            @dragover.prevent="onDragOver($event, index)"
            @drop.prevent="onDrop"
            @dragend="dragId = dropIndex = null"
        >
            <span v-if="dropIndex === index && dragId" class="absolute -top-px right-2 left-2 h-0.5 rounded-full bg-accent"></span>
            <div
                role="button"
                tabindex="0"
                class="flex h-10 cursor-pointer items-center gap-2 rounded-ui pr-1 pl-1 text-[13px] transition-colors pointer-coarse:h-13 pointer-coarse:pl-2 pointer-coarse:text-[15px]"
                :class="[
                    block.id === selectedId ? 'bg-accent-soft text-ink ring-1 ring-accent/30' : 'hover:bg-hover',
                    dragId === block.id ? 'opacity-40' : '',
                ]"
                @click="$emit('select', block.id)"
                @keydown.enter.prevent="$emit('select', block.id)"
                @keydown.alt.up.prevent="!readonly && $emit('move', block.id, index - 1)"
                @keydown.alt.down.prevent="!readonly && $emit('move', block.id, index + 1)"
            >
                <span v-if="!readonly" class="flex w-4 cursor-grab justify-center text-faint group-hover:text-muted pointer-coarse:hidden" title="Arrastar para ordenar"><Icon name="grip" :size="14" /></span>
                <span class="w-4 font-mono text-[11px] text-faint">{{ index + 1 }}</span>
                <span class="flex min-w-0 flex-1 flex-col leading-tight" :class="block.hidden ? 'opacity-45' : ''">
                    <span class="truncate font-medium">{{ definition(block)?.name ?? block.type }}</span>
                    <span class="truncate text-xs text-muted">{{ summary(block) }}</span>
                </span>
                <!-- Touch screens cannot drag: there, up and down are always shown (and hide/duplicate live in Conteúdo and the preview). -->
                <span v-if="!readonly" class="flex opacity-0 group-focus-within:opacity-100 group-hover:opacity-100 pointer-coarse:opacity-100" :class="block.hidden ? 'opacity-100' : ''">
                    <button type="button" class="btn btn-ghost btn-icon h-7 w-7 text-muted" title="Subir" :aria-label="`Subir «${definition(block)?.name ?? block.type}»`" :disabled="index === 0" @click.stop="$emit('move', block.id, index - 1)">
                        <Icon name="arrowUp" :size="14" />
                    </button>
                    <button type="button" class="btn btn-ghost btn-icon h-7 w-7 text-muted" title="Descer" :aria-label="`Descer «${definition(block)?.name ?? block.type}»`" :disabled="index === blocks.length - 1" @click.stop="$emit('move', block.id, index + 1)">
                        <Icon name="arrowDown" :size="14" />
                    </button>
                    <button type="button" class="btn btn-ghost btn-icon h-7 w-7 text-muted" :class="block.hidden ? '' : 'pointer-coarse:hidden'" :title="block.hidden ? 'Mostrar' : 'Esconder'" :aria-label="block.hidden ? 'Mostrar bloco' : 'Esconder bloco'" @click.stop="$emit('toggle-hidden', block.id)">
                        <Icon :name="block.hidden ? 'eyeOff' : 'eye'" :size="14" />
                    </button>
                    <button type="button" class="btn btn-ghost btn-icon h-7 w-7 text-muted pointer-coarse:hidden" title="Duplicar" aria-label="Duplicar bloco" @click.stop="$emit('duplicate', block.id)"><Icon name="copy" :size="14" /></button>
                </span>
            </div>
        </li>
        <li v-if="dropIndex === blocks.length && dragId" class="mx-2 h-0.5 rounded-full bg-accent"></li>
    </ol>
</template>

<script setup>
import { ref } from 'vue';
import Icon from '../components/ui/Icon.vue';

const props = defineProps({
    blocks: { type: Array, required: true },
    catalog: { type: Array, required: true },
    selectedId: { type: String, default: null },
    readonly: { type: Boolean, default: false },
});
const emit = defineEmits(['select', 'move', 'duplicate', 'toggle-hidden']);

const dragId = ref(null);
const dropIndex = ref(null);

function definition(block) {
    return props.catalog.find((d) => d.type === block.type);
}

/** The first bit of text in a block, so blocks of the same type can be told apart. */
function summary(block) {
    const fields = definition(block)?.fields ?? [];
    for (const field of fields) {
        const value = block.data?.[field.handle];
        if (typeof value === 'string' && value.trim() && ['text', 'textarea', 'richtext'].includes(field.type)) {
            return value.replace(/<[^>]+>/g, ' ').trim();
        }
    }
    // A block whose text is all in a list (a slideshow's slides): the first item's text.
    for (const field of fields) {
        const first = field.type === 'repeater' ? block.data?.[field.handle]?.[0] : null;
        const key = first && (field.options?.item_label ?? field.options?.fields?.find((sub) => sub.type === 'text')?.handle);
        if (key && typeof first[key] === 'string' && first[key].trim()) {
            return first[key].trim();
        }
    }
    return block.hidden ? 'Escondido' : 'Sem texto';
}

function onDragStart(event, id) {
    dragId.value = id;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', id);
}

function onDragOver(event, index) {
    const rect = event.currentTarget.getBoundingClientRect();
    dropIndex.value = event.clientY > rect.top + rect.height / 2 ? index + 1 : index;
}

function onDrop() {
    const from = props.blocks.findIndex((b) => b.id === dragId.value);
    if (from >= 0 && dropIndex.value !== null) {
        const to = dropIndex.value > from ? dropIndex.value - 1 : dropIndex.value;
        emit('move', dragId.value, to);
    }
    dragId.value = null;
    dropIndex.value = null;
}
</script>
