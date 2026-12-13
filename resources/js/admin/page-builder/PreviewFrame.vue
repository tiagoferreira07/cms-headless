<template>
    <div ref="stage" class="relative size-full">
        <div
            class="absolute top-0 left-1/2 origin-top overflow-hidden rounded-[8px] border border-line bg-white shadow-[0_1px_2px_rgb(0_0_0/0.04),0_12px_32px_-12px_rgb(0_0_0/0.12)] transition-[width] duration-200"
            :style="{ width: `${logicalWidth}px`, height: `${stageSize.height / scale}px`, transform: `translateX(-50%) scale(${scale})` }"
        >
            <iframe v-if="previewUrl" :key="attempt" ref="frame" :src="previewUrl" title="Pré-visualização da página" class="block size-full" @load="attach"></iframe>
        </div>

        <div
            v-if="status !== 'ready'"
            class="absolute top-0 flex flex-col items-center justify-center gap-3 rounded-[8px] border border-line bg-surface px-6 text-center text-[13px] text-muted"
            :style="viewportStyle"
            :role="status === 'broken' ? 'alert' : 'status'"
        >
            <template v-if="status === 'loading'">A carregar a pré-visualização…</template>
            <template v-else-if="status === 'none'">Esta página não tem pré-visualização.</template>
            <template v-else>
                <span>Não foi possível abrir a pré-visualização. O link pode ter expirado.</span>
                <button type="button" class="btn" @click="retry">Tentar de novo</button>
            </template>
        </div>

        <div class="pointer-events-none absolute top-0 overflow-hidden rounded-[8px]" :style="viewportStyle" aria-hidden="true">
            <div v-if="hoverBox && hoverId !== selectedId" class="absolute border border-dashed border-accent/70" :style="boxStyle(hoverBox)"></div>
            <div v-if="selectedBox" class="absolute border-2 border-accent" :style="boxStyle(selectedBox)">
                <span
                    class="absolute left-[-2px] bg-accent px-2 py-0.5 text-[11px] font-medium text-white"
                    :class="selectedBox.top * scale < 22 ? 'top-0 rounded-br-[4px]' : '-top-px -translate-y-full rounded-t-[4px]'"
                >{{ labels[selectedId] }}</span>
            </div>
        </div>

        <div v-if="selectedBox && !readonly" class="absolute" :style="viewportStyle" style="pointer-events: none">
            <div class="pointer-events-auto absolute right-2 flex rounded-ui border border-line bg-surface p-0.5 shadow-pop" :style="toolbarStyle">
                <button type="button" class="btn btn-ghost btn-icon h-7 w-7" title="Subir" aria-label="Subir bloco" :disabled="isFirst" @click="$emit('move', -1)"><Icon name="arrowUp" :size="14" /></button>
                <button type="button" class="btn btn-ghost btn-icon h-7 w-7" title="Descer" aria-label="Descer bloco" :disabled="isLast" @click="$emit('move', 1)"><Icon name="arrowDown" :size="14" /></button>
                <button type="button" class="btn btn-ghost btn-icon h-7 w-7" title="Duplicar" aria-label="Duplicar bloco" @click="$emit('duplicate')"><Icon name="copy" :size="14" /></button>
                <button type="button" class="btn btn-ghost btn-icon btn-danger h-7 w-7" title="Apagar" aria-label="Apagar bloco" @click="$emit('remove')"><Icon name="trash" :size="14" /></button>
            </div>
            <button
                v-if="insertVisible"
                type="button"
                class="pointer-events-auto absolute flex h-6 -translate-x-1/2 -translate-y-1/2 items-center gap-1 rounded-full bg-accent pr-2.5 pl-1.5 text-[11px] font-medium text-white shadow-pop hover:bg-[#0062c4] pointer-coarse:h-11 pointer-coarse:pr-4 pointer-coarse:pl-3 pointer-coarse:text-[14px]"
                :style="insertStyle"
                @click="$emit('insert')"
            >
                <Icon name="plus" :size="13" /> Inserir aqui
            </button>
        </div>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import Icon from '../components/ui/Icon.vue';

/**
 * The live preview. The iframe shows the page with the public site's layout;
 * the block list inside it ([data-cms-blocks]) is swapped with each new draft
 * render, so the page never reloads or loses its scroll position.
 *
 * The preview page is served from the same origin as the panel, so the
 * editor reads it directly: it finds blocks by data-block-id, draws the
 * selection over the iframe and listens for clicks. The site needs no
 * editor code of its own.
 */
const props = defineProps({
    previewUrl: { type: String, default: null },
    /** The draft's blocks drawn by the server; null keeps what the link shows (the saved page). */
    html: { type: String, default: null },
    selectedId: { type: String, default: null },
    labels: { type: Object, default: () => ({}) },
    device: { type: String, default: 'desktop' },
    isFirst: { type: Boolean, default: false },
    isLast: { type: Boolean, default: false },
    readonly: { type: Boolean, default: false },
});
const emit = defineEmits(['select', 'move', 'duplicate', 'remove', 'insert', 'retry']);

/** Each device is drawn at its real width, then scaled down to fit the space. */
const WIDTHS = { desktop: 1280, tablet: 768, phone: 390 };
const stageSize = ref({ width: 0, height: 0 });
const logicalWidth = computed(() => WIDTHS[props.device] ?? WIDTHS.desktop);
const scale = computed(() => (stageSize.value.width ? Math.min(1, stageSize.value.width / logicalWidth.value) : 1));
const viewportStyle = computed(() => {
    const width = logicalWidth.value * scale.value;
    return { left: `${(stageSize.value.width - width) / 2}px`, width: `${width}px`, height: `${stageSize.value.height}px` };
});

/** none: no preview link; loading: the iframe is opening it; broken: it opened without [data-cms-blocks]. */
const loadState = ref('loading');
const status = computed(() => (props.previewUrl ? loadState.value : 'none'));
const attempt = ref(0);

/** Opens the preview again; the editor also asks for a fresh signed link. */
function retry() {
    attempt.value++;
    loadState.value = 'loading';
    emit('retry');
}

const frame = ref(null);
const stage = ref(null);
const hoverId = ref(null);
const selectedBox = ref(null);
const hoverBox = ref(null);

let doc = null;
let container = null;
let resizeObserver = null;

function attach() {
    doc = frame.value?.contentDocument;
    container = doc?.querySelector('[data-cms-blocks]');
    if (!doc || !container) {
        // An expired or altered link answers 403, a server error 500: neither has the block list.
        loadState.value = 'broken';
        return;
    }
    const style = doc.createElement('style');
    style.textContent = '[data-block-id]{cursor:pointer} [data-cms-blocks] a{cursor:pointer}';
    doc.head.appendChild(style);

    doc.addEventListener('click', onClick, true);
    doc.addEventListener('submit', (event) => event.preventDefault(), true);
    doc.addEventListener('mouseover', onHover);
    doc.addEventListener('mouseleave', () => (hoverId.value = null));
    doc.addEventListener('scroll', measure, { passive: true });
    frame.value.contentWindow.addEventListener('resize', measure);

    if (props.html !== null) {
        container.innerHTML = props.html;
    }
    loadState.value = 'ready';
    measure();
}

function blockFrom(target) {
    return target?.closest?.('[data-block-id]') ?? null;
}

function onClick(event) {
    // Nothing in the preview navigates, inside a block or in the layout's header and footer.
    if (event.target.closest?.('a, button, [type=submit]')) {
        event.preventDefault();
    }
    const block = blockFrom(event.target);
    if (block) {
        event.preventDefault();
        emit('select', block.dataset.blockId);
    }
}

function onHover(event) {
    hoverId.value = blockFrom(event.target)?.dataset.blockId ?? null;
    measure();
}

function boxOf(id) {
    const el = id && container?.querySelector(`[data-block-id="${CSS.escape(id)}"]`);
    if (!el) {
        return null;
    }
    const r = el.getBoundingClientRect();
    return { top: r.top, left: r.left, width: r.width, height: r.height };
}

function measure() {
    selectedBox.value = boxOf(props.selectedId);
    hoverBox.value = boxOf(hoverId.value);
}

function boxStyle(box) {
    const s = scale.value;
    return { top: `${box.top * s}px`, left: `${box.left * s}px`, width: `${box.width * s}px`, height: `${box.height * s}px` };
}

const toolbarStyle = computed(() => {
    const box = selectedBox.value;
    const bottom = (box.top + box.height) * scale.value;
    return { top: `${Math.min(Math.max(box.top * scale.value + 8, 8), bottom - 40)}px` };
});

const insertVisible = computed(() => {
    const bottom = (selectedBox.value.top + selectedBox.value.height) * scale.value;
    return bottom > 0 && bottom < stageSize.value.height - 8;
});

const insertStyle = computed(() => {
    const box = selectedBox.value;
    return { top: `${(box.top + box.height) * scale.value}px`, left: `${(box.left + box.width / 2) * scale.value}px` };
});

function scrollToSelected() {
    const el = props.selectedId && container?.querySelector(`[data-block-id="${CSS.escape(props.selectedId)}"]`);
    if (!el) {
        return;
    }
    const r = el.getBoundingClientRect();
    const viewport = frame.value.contentWindow.innerHeight;
    if (r.top < 0 || r.top > viewport - 80) {
        el.scrollIntoView({ block: 'start', behavior: 'smooth' });
    }
}

watch(
    () => props.html,
    async (html) => {
        if (container && html !== null) {
            container.innerHTML = html;
            await nextTick();
            measure();
        }
    },
);

watch(
    () => props.selectedId,
    () => {
        measure();
        scrollToSelected();
    },
);

watch(
    () => props.previewUrl,
    () => {
        loadState.value = 'loading';
        doc = null;
        container = null;
    },
);

watch(
    () => props.device,
    () => setTimeout(measure, 250),
);

watch(stage, (el) => {
    resizeObserver?.disconnect();
    if (el) {
        resizeObserver = new ResizeObserver(([entry]) => {
            stageSize.value = { width: entry.contentRect.width, height: entry.contentRect.height };
            nextTick(measure);
        });
        resizeObserver.observe(el);
    }
});

onBeforeUnmount(() => resizeObserver?.disconnect());
</script>
