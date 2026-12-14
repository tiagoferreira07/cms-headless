<template>
    <section aria-label="Pré-visualização" class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 pr-2.5 pl-4">
            <span class="flex min-w-0 items-center gap-2 text-[13px] text-muted max-md:text-[14px]" role="status">
                <span aria-hidden="true" class="size-1.5 shrink-0 rounded-full" :class="dotClass"></span>
                <span class="min-w-0">{{ caption }}</span>
            </span>
            <div role="group" aria-label="Largura da pré-visualização" class="flex gap-0.5 rounded-[9px] bg-hover p-[3px]">
                <button
                    v-for="option in DEVICES"
                    :key="option.value"
                    type="button"
                    class="h-7 rounded-[7px] px-3 text-[13px] font-medium transition-colors pointer-coarse:h-11 max-md:text-[14px]"
                    :class="device === option.value ? 'bg-surface text-ink shadow-[0_1px_2px_rgb(0_0_0/0.08)]' : 'text-muted hover:text-ink'"
                    :aria-pressed="device === option.value ? 'true' : 'false'"
                    @click="emit('update:device', option.value)"
                >
                    {{ option.label }}
                </button>
            </div>
        </div>

        <div class="bg-canvas p-3 md:p-5">
            <div ref="stage" class="w-full">
                <div
                    class="relative mx-auto overflow-hidden bg-surface shadow-[0_0_0_1px_var(--color-line)]"
                    :class="device === 'phone' ? 'rounded-[18px]' : 'rounded-[10px]'"
                    :style="{ width: `${frameWidth}px`, height: `${frameHeight}px` }"
                >
                    <iframe
                        v-for="doc in docs"
                        :key="doc.id"
                        :srcdoc="doc.html"
                        :title="part === 'footer' ? 'Pré-visualização do rodapé do site' : 'Pré-visualização do cabeçalho do site'"
                        class="absolute top-0 left-0 origin-top-left border-0"
                        :class="doc.id === shownId ? '' : 'invisible'"
                        :style="{ width: `${logicalWidth}px`, height: `${frameHeight / scale}px`, transform: `scale(${scale})` }"
                        @load="onLoad(doc, $event.target)"
                    ></iframe>

                    <div v-if="overlay" class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-surface px-6 text-center text-[13px] text-muted max-md:text-[14px]">
                        <template v-if="overlay === 'loading'">A carregar a pré-visualização…</template>
                        <template v-else-if="overlay === 'no-home'">
                            <span class="max-w-sm">{{ message || 'O site ainda não tem página inicial.' }} Crie-a em Páginas para ver aqui o cabeçalho e o rodapé.</span>
                            <RouterLink :to="{ name: 'pages', params: { siteId } }" class="btn">Abrir Páginas</RouterLink>
                        </template>
                        <template v-else-if="overlay === 'invalid'">Corrija os campos assinalados para ver a pré-visualização.</template>
                        <template v-else>
                            <span class="max-w-sm">Não foi possível mostrar a pré-visualização{{ message ? `: ${message}` : '.' }}</span>
                            <button type="button" class="btn" @click="emit('retry')">Tentar de novo</button>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';

/**
 * The live preview of the Aparência screen: the home page drawn by the server with the values not
 * saved yet (POST …/appearance/preview), in an iframe's srcdoc. The document is of the panel's
 * origin, so it takes the panel's Content-Security-Policy: the site's CSS and scripts load from
 * this origin, and an inline <script> in the layout would not run here.
 *
 * Each new document loads in a second iframe behind the first and takes its place once loaded,
 * so the preview never flashes white while it updates. Links and forms inside do nothing.
 */
const props = defineProps({
    siteId: { type: String, required: true },
    /** The latest document; null while there is none yet. */
    html: { type: String, default: null },
    /** loading | updating | ready | invalid | no-home | error */
    status: { type: String, default: 'loading' },
    /** The server's message, for no-home and error. */
    message: { type: String, default: '' },
    device: { type: String, default: 'desktop' },
    /** header shows the top of the page; footer scrolls down to its end. */
    part: { type: String, default: 'header' },
});
const emit = defineEmits(['update:device', 'retry']);

const DEVICES = [
    { value: 'desktop', label: 'Computador' },
    { value: 'phone', label: 'Telemóvel' },
];
/** The width each device is drawn at, as in the page editor; then scaled down to fit. */
const WIDTHS = { desktop: 1280, phone: 390 };
/** Height of the preview on screen: [narrow card (a phone), wide card]. */
const HEIGHTS = {
    header: { desktop: [220, 380], phone: [240, 520] },
    footer: { desktop: [300, 440], phone: [400, 560] },
};

const stage = ref(null);
const available = ref(0);
let resizeObserver = null;

watch(stage, (el) => {
    resizeObserver?.disconnect();
    if (el) {
        resizeObserver = new ResizeObserver(([entry]) => (available.value = entry.contentRect.width));
        resizeObserver.observe(el);
    }
});
onBeforeUnmount(() => resizeObserver?.disconnect());

const logicalWidth = computed(() => WIDTHS[props.device] ?? WIDTHS.desktop);
const frameWidth = computed(() => Math.min(available.value || logicalWidth.value, props.device === 'phone' ? WIDTHS.phone : Infinity));
const scale = computed(() => Math.min(1, frameWidth.value / logicalWidth.value));
const frameHeight = computed(() => {
    const heights = (HEIGHTS[props.part] ?? HEIGHTS.header)[props.device] ?? HEIGHTS.header.desktop;
    return available.value && available.value < 600 ? heights[0] : heights[1];
});

const docs = ref([]);
const shownId = ref(null);
let lastId = 0;
const frames = new Map();

watch(
    () => props.html,
    (html) => {
        if (html !== null) {
            docs.value = [...docs.value.filter((doc) => doc.id === shownId.value), { id: ++lastId, html }];
        }
    },
    { immediate: true },
);

function onLoad(doc, frame) {
    if (shownId.value !== null && doc.id < shownId.value) {
        return;
    }
    const page = frame.contentDocument;
    if (page) {
        // Nothing in the preview navigates: links, the skip link and forms stay where they are.
        page.addEventListener('click', (event) => event.target.closest?.('a[href], [type=submit]') && event.preventDefault(), true);
        page.addEventListener('submit', (event) => event.preventDefault(), true);
        frames.set(doc.id, frame);
        scrollToPart(frame);
        // Web fonts can change the page's height after the load event.
        page.fonts?.ready.then(() => scrollToPart(frame));
    }
    shownId.value = doc.id;
    docs.value = docs.value.filter((other) => other.id >= doc.id);
    for (const id of frames.keys()) {
        if (id < doc.id) {
            frames.delete(id);
        }
    }
}

function scrollToPart(frame) {
    const page = frame.contentDocument;
    if (page?.scrollingElement) {
        frame.contentWindow.scrollTo({ top: props.part === 'footer' ? page.scrollingElement.scrollHeight : 0, behavior: 'instant' });
    }
}

watch(
    () => [props.part, props.device],
    () => {
        const frame = frames.get(shownId.value);
        // After the new size is drawn.
        frame && requestAnimationFrame(() => scrollToPart(frame));
    },
);

/** What covers the preview: nothing while a document is shown, unless there is no home page. */
const overlay = computed(() => {
    if (props.status === 'no-home') {
        return 'no-home';
    }
    if (shownId.value !== null) {
        return null;
    }
    return { loading: 'loading', updating: 'loading', ready: 'loading', invalid: 'invalid' }[props.status] ?? 'error';
});

const caption = computed(
    () =>
        ({
            loading: 'A carregar…',
            updating: 'A atualizar…',
            invalid: 'Corrija os campos assinalados para atualizar',
            'no-home': 'Sem página inicial',
            error: 'Pré-visualização indisponível',
        })[props.status] ?? (props.part === 'footer' ? 'Pré-visualização do fim da página inicial' : 'Pré-visualização com a página inicial'),
);

const dotClass = computed(
    () =>
        ({
            loading: 'animate-pulse bg-accent motion-reduce:animate-none',
            updating: 'animate-pulse bg-accent motion-reduce:animate-none',
            invalid: 'bg-warn',
            'no-home': 'bg-faint',
            error: 'bg-danger',
        })[props.status] ?? 'bg-ok',
);
</script>
