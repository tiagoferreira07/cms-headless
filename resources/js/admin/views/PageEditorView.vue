<template>
    <div class="flex h-screen flex-col overflow-hidden bg-canvas">
        <header class="grid h-12 shrink-0 grid-cols-[1fr_auto_1fr] items-center gap-3 border-b border-line bg-surface px-2">
            <div class="flex min-w-0 items-center gap-2">
                <RouterLink :to="{ name: 'pages', params: { siteId } }" class="btn btn-ghost btn-icon text-muted" title="Voltar às páginas" aria-label="Voltar às páginas"><Icon name="arrowLeft" /></RouterLink>
                <span class="h-5 w-px bg-line"></span>
                <div v-if="page" class="flex min-w-0 items-baseline gap-2 pl-1">
                    <span class="truncate text-[13.5px] font-semibold">{{ page.title || 'Sem título' }}</span>
                    <span class="tag truncate">{{ page.path }}</span>
                </div>
                <StatusDot v-if="page" :entry="page" class="ml-1 shrink-0" />
            </div>

            <div class="flex items-center gap-1">
                <button type="button" class="btn btn-ghost btn-icon" title="Desfazer (⌘Z)" aria-label="Desfazer" :disabled="!editor.state.past.length" @click="editor.undo"><Icon name="undo" /></button>
                <button type="button" class="btn btn-ghost btn-icon" title="Refazer (⇧⌘Z)" aria-label="Refazer" :disabled="!editor.state.future.length" @click="editor.redo"><Icon name="redo" /></button>
                <span class="mx-1.5 h-5 w-px bg-line"></span>
                <div role="group" aria-label="Largura da pré-visualização" class="flex rounded-ui bg-hover p-0.5">
                    <button
                        v-for="d in DEVICES"
                        :key="d.value"
                        type="button"
                        class="flex h-7 w-8 items-center justify-center rounded-[4px] transition-colors"
                        :class="device === d.value ? 'bg-surface text-ink shadow-[0_1px_2px_rgb(0_0_0/0.1)]' : 'text-muted hover:text-ink'"
                        :title="d.label"
                        :aria-label="d.label"
                        :aria-pressed="device === d.value"
                        @click="device = d.value"
                    >
                        <Icon :name="d.value" :size="15" />
                    </button>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2">
                <span class="hidden text-xs text-muted lg:inline">{{ saveLabel }}</span>
                <button type="button" class="btn btn-ghost btn-icon text-muted" :title="isDark ? 'Modo claro' : 'Modo escuro'" :aria-label="isDark ? 'Mudar para modo claro' : 'Mudar para modo escuro'" @click="setTheme(isDark ? 'light' : 'dark')">
                    <Icon :name="isDark ? 'sun' : 'moon'" />
                </button>
                <a v-if="page?.url" :href="page.url" target="_blank" rel="noopener" class="btn btn-ghost btn-icon text-muted" title="Ver no site" aria-label="Ver no site"><Icon name="external" /></a>
                <button type="button" class="btn" :disabled="!canEdit || busy || !editor.dirty.value" @click="save()">Gravar</button>
                <button type="button" class="btn btn-primary" :disabled="!page || !canEdit || busy" @click="publish">{{ page?.status === 'published' ? 'Publicar alterações' : 'Publicar' }}</button>
            </div>
        </header>

        <div v-if="localDraft" class="flex shrink-0 items-center gap-3 border-b border-notice-line bg-notice px-4 py-2 text-[13px]">
            <Icon name="clock" :size="15" class="text-warn" />
            <span class="flex-1">Este navegador tem alterações a esta página que não foram gravadas ({{ formatDate(localDraft.at) }}).</span>
            <button type="button" class="btn h-7" @click="recoverDraft">Recuperar</button>
            <button type="button" class="btn btn-ghost h-7" @click="discardDraft">Descartar</button>
        </div>

        <div v-if="page" class="grid min-h-0 flex-1 grid-cols-[280px_minmax(0,1fr)_340px]">
            <aside class="flex min-h-0 flex-col border-r border-line bg-surface">
                <div role="tablist" class="flex shrink-0 gap-4 border-b border-line px-4">
                    <button
                        v-for="tab in TABS"
                        :key="tab.value"
                        type="button"
                        role="tab"
                        class="-mb-px h-10 border-b-2 text-[13px] font-medium transition-colors"
                        :class="leftTab === tab.value ? 'border-ink text-ink' : 'border-transparent text-muted hover:text-ink'"
                        :aria-selected="leftTab === tab.value"
                        @click="leftTab = tab.value"
                    >
                        {{ tab.label }}<span v-if="tab.value === 'structure'" class="ml-1.5 font-mono text-[11px] text-faint">{{ page.blocks.length }}</span>
                    </button>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto p-2">
                    <template v-if="leftTab === 'structure'">
                        <StructureList
                            :blocks="page.blocks"
                            :catalog="catalog"
                            :selected-id="editor.state.selectedId"
                            @select="select"
                            @move="editor.moveBlock"
                            @duplicate="editor.duplicateBlock"
                            @toggle-hidden="editor.toggleHidden"
                        />
                        <div v-if="!page.blocks.length" class="flex flex-col items-center gap-2 px-4 py-10 text-center text-[13px] text-muted">
                            <Icon name="layers" :size="20" class="text-faint" />
                            A página ainda não tem blocos.
                        </div>
                        <button type="button" class="btn mt-2 w-full border-dashed text-muted" :disabled="!canEdit" @click="openCatalog(null)"><Icon name="plus" :size="14" /> Adicionar bloco</button>
                    </template>
                    <div v-else class="p-2">
                        <p v-if="insertAt !== null" class="mb-3 flex items-center gap-1.5 text-xs text-muted">
                            <Icon name="corner" :size="13" /> Entra a seguir a «{{ labels[page.blocks[insertAt - 1]?.id] }}»
                        </p>
                        <BlockCatalog :catalog="catalog" @pick="add" />
                    </div>
                </div>
            </aside>

            <section class="relative flex min-h-0 min-w-0 flex-col">
                <div class="flex h-9 shrink-0 items-center justify-between px-5 text-xs text-muted">
                    <span class="flex items-center gap-1.5">
                        <span class="size-1.5 rounded-full" :class="rendering ? 'animate-pulse bg-accent' : renderError ? 'bg-danger' : 'bg-ok'"></span>
                        {{ rendering ? 'A atualizar…' : renderError ? renderError : 'Pré-visualização ao vivo · ainda não gravado' }}
                    </span>
                </div>
                <div class="min-h-0 flex-1 px-5 pb-5">
                    <PreviewFrame
                        :preview-url="page.preview_url ?? null"
                        :html="html"
                        :selected-id="editor.state.selectedId"
                        :labels="labels"
                        :device="device"
                        :is-first="selectedIndex === 0"
                        :is-last="selectedIndex === page.blocks.length - 1"
                        @select="select"
                        @move="(delta) => editor.moveBlock(editor.state.selectedId, selectedIndex + delta)"
                        @duplicate="editor.duplicateBlock(editor.state.selectedId)"
                        @remove="editor.removeBlock(editor.state.selectedId)"
                        @insert="openCatalog(selectedIndex + 1)"
                        @retry="refreshPreviewUrl"
                    />
                </div>
            </section>

            <aside class="flex min-h-0 flex-col border-l border-line bg-surface">
                <template v-if="selectedBlock">
                    <div class="flex shrink-0 items-start gap-2 border-b border-line px-4 py-3">
                        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span class="flex items-center gap-2 text-[13.5px] font-semibold">{{ selectedDefinition?.name ?? selectedBlock.type }}<span class="tag">{{ selectedBlock.type }}</span></span>
                            <span v-if="selectedDefinition?.description" class="text-xs text-muted">{{ selectedDefinition.description }}</span>
                        </div>
                        <button type="button" class="btn btn-ghost btn-icon -mr-1 text-muted" title="Fechar (Esc)" aria-label="Fechar bloco" @click="editor.state.selectedId = null"><Icon name="x" /></button>
                    </div>
                    <fieldset :disabled="!canEdit" class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-4 py-4">
                        <FieldInput
                            v-for="field in selectedDefinition?.fields ?? []"
                            :key="selectedBlock.id + field.handle"
                            :field="field"
                            :model-value="selectedBlock.data?.[field.handle] ?? null"
                            :site-id="siteId"
                            :show-handle="false"
                            :error="fieldError(field.handle)"
                            @update:model-value="editor.setField(selectedBlock.id, field.handle, $event)"
                        />
                        <p v-if="!selectedDefinition" class="text-[13px] text-muted">Este componente já não existe no código. Pode apagá-lo ou deixá-lo escondido.</p>
                    </fieldset>
                    <div class="flex shrink-0 items-center justify-between border-t border-line px-4 py-2.5">
                        <button type="button" class="btn btn-ghost h-7 px-2 text-muted" @click="editor.toggleHidden(selectedBlock.id)">
                            <Icon :name="selectedBlock.hidden ? 'eye' : 'eyeOff'" :size="14" /> {{ selectedBlock.hidden ? 'Mostrar' : 'Esconder' }}
                        </button>
                        <button type="button" class="btn btn-ghost btn-danger h-7 px-2" :disabled="!canEdit" @click="editor.removeBlock(selectedBlock.id)"><Icon name="trash" :size="14" /> Apagar bloco</button>
                    </div>
                </template>

                <template v-else>
                    <div class="flex shrink-0 flex-col gap-0.5 border-b border-line px-4 py-3">
                        <span class="text-[13.5px] font-semibold">Página</span>
                        <span class="text-xs text-muted">Escolha um bloco na pré-visualização para o editar.</span>
                    </div>
                    <fieldset :disabled="!canEdit" class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-4 py-4">
                        <label class="label">
                            Título
                            <input :value="page.title" class="input" @input="editor.setPage('title', $event.target.value)" />
                        </label>
                        <label class="label">
                            Endereço
                            <span class="flex items-center rounded-ui border border-control focus-within:border-accent focus-within:ring-2 focus-within:ring-accent/15">
                                <span class="truncate pl-2.5 font-mono text-xs text-muted">{{ parentPath }}/</span>
                                <input :value="page.slug" class="min-w-0 flex-1 bg-transparent py-[7px] pr-2.5 font-mono text-[13px] outline-none" :disabled="page.path === '/'" @input="editor.setPage('slug', slugify($event.target.value, '-'))" />
                            </span>
                        </label>
                        <label class="label">
                            Página-mãe
                            <select :value="page.parent_id ?? ''" class="input" :disabled="page.path === '/'" @change="editor.setPage('parent_id', $event.target.value || null)">
                                <option value="">Nenhuma (primeiro nível)</option>
                                <option v-for="p in parentOptions" :key="p.id" :value="p.id">{{ p.path }} · {{ p.title }}</option>
                            </select>
                        </label>

                        <div class="mt-2 flex flex-col gap-4 border-t border-line pt-4">
                            <span class="eyebrow">Motores de busca</span>
                            <div class="rounded-ui border border-line bg-subtle p-3">
                                <p class="truncate text-[12px] text-muted">{{ siteDomain }}{{ page.path }}</p>
                                <p class="truncate text-[15px] text-accent">{{ page.seo.title || page.title }}</p>
                                <p class="line-clamp-2 text-[12.5px] text-muted">{{ page.seo.description || 'Sem descrição: os motores de busca escolhem um excerto da página.' }}</p>
                            </div>
                            <label class="label">
                                <span class="flex justify-between">Título para pesquisa <span class="hint" :class="(page.seo.title ?? '').length > 60 ? 'text-warn' : ''">{{ (page.seo.title ?? '').length }}/60</span></span>
                                <input :value="page.seo.title" class="input" :placeholder="page.title" @input="editor.setSeo('title', $event.target.value)" />
                            </label>
                            <label class="label">
                                <span class="flex justify-between">Descrição <span class="hint" :class="(page.seo.description ?? '').length > 160 ? 'text-warn' : ''">{{ (page.seo.description ?? '').length }}/160</span></span>
                                <textarea :value="page.seo.description" rows="3" class="input leading-normal" @input="editor.setSeo('description', $event.target.value)"></textarea>
                            </label>
                            <label class="flex items-center gap-2 text-[13px]">
                                <input type="checkbox" :checked="page.seo.noindex" class="size-4 accent-accent" @change="editor.setSeo('noindex', $event.target.checked)" />
                                Esconder dos motores de busca
                            </label>
                        </div>
                    </fieldset>
                </template>
            </aside>
        </div>

        <div v-else class="flex flex-1 items-center justify-center text-[13px] text-muted">{{ loadError || 'A abrir a página…' }}</div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRoute } from 'vue-router';
import FieldInput from '../components/FieldInput.vue';
import StatusDot from '../components/StatusDot.vue';
import Icon from '../components/ui/Icon.vue';
import BlockCatalog from '../page-builder/BlockCatalog.vue';
import { createEditor } from '../page-builder/editorState';
import { getPage, listBlocks, listPages, renderPreview, savePage } from '../page-builder/pagesApi';
import PreviewFrame from '../page-builder/PreviewFrame.vue';
import StructureList from '../page-builder/StructureList.vue';
import { can, formatDate, notify, session } from '../session';
import { slugify } from '../text';
import { setTheme, theme } from '../theme';

const DEVICES = [
    { value: 'desktop', label: 'Computador' },
    { value: 'tablet', label: 'Tablet (768 px)' },
    { value: 'phone', label: 'Telemóvel (390 px)' },
];
const TABS = [
    { value: 'structure', label: 'Estrutura' },
    { value: 'add', label: 'Adicionar' },
];
const RENDER_DELAY_MS = 300;
const isDark = computed(() => theme.value === 'dark' || (theme.value === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches));

const route = useRoute();
const siteId = computed(() => route.params.siteId);
const pageId = computed(() => route.params.pageId);
const canEdit = computed(() => can(siteId.value, 'edit'));
const site = computed(() => session.sites.find((s) => s.id === siteId.value));
const siteDomain = computed(() => site.value?.domains?.[0] ?? 'www.exemplo.pt');

const editor = createEditor();
const page = computed(() => editor.state.page);
const catalog = ref([]);
const allPages = ref([]);
const loadError = ref(null);
const busy = ref(false);
const savedAt = ref(null);
const validation = ref(null);

const device = ref('desktop');
const leftTab = ref('structure');
const insertAt = ref(null);

const html = ref('');
const rendering = ref(false);
const renderError = ref(null);

const selectedBlock = editor.selected;
const selectedIndex = computed(() => page.value?.blocks.findIndex((b) => b.id === editor.state.selectedId) ?? -1);
const selectedDefinition = computed(() => catalog.value.find((d) => d.type === selectedBlock.value?.type));
const labels = computed(() => Object.fromEntries((page.value?.blocks ?? []).map((b) => [b.id, catalog.value.find((d) => d.type === b.type)?.name ?? b.type])));

const parentOptions = computed(() => allPages.value.filter((p) => p.id !== pageId.value && p.path !== '/' && !p.path.startsWith(`${page.value?.path}/`)));
const parentPath = computed(() => allPages.value.find((p) => p.id === page.value?.parent_id)?.path ?? '');

const saveLabel = computed(() => {
    if (busy.value) {
        return 'A gravar…';
    }
    if (editor.dirty.value) {
        return 'Alterações por gravar';
    }
    return savedAt.value ? `Gravado às ${savedAt.value}` : 'Tudo gravado';
});

function select(id) {
    editor.state.selectedId = id;
    leftTab.value = 'structure';
}

function openCatalog(at) {
    insertAt.value = at;
    leftTab.value = 'add';
}

function add(definition) {
    editor.addBlock(definition, insertAt.value);
    insertAt.value = null;
    leftTab.value = 'structure';
}

function fieldError(handle) {
    const index = selectedIndex.value;
    return validation.value?.field(`blocks.${index}.data.${handle}`) ?? null;
}

/* Live preview: render the draft 300 ms after the last change. */
let renderTimer;
let renderRun = 0;
watch(
    () => page.value && JSON.stringify(page.value.blocks),
    (value) => {
        if (!value) {
            return;
        }
        clearTimeout(renderTimer);
        renderTimer = setTimeout(render, RENDER_DELAY_MS);
    },
);

async function render() {
    const run = ++renderRun;
    rendering.value = true;
    try {
        const result = await renderPreview(siteId.value, editor.snapshot());
        if (run === renderRun) {
            html.value = result;
            renderError.value = null;
            validation.value = null;
        }
    } catch (error) {
        if (run === renderRun) {
            validation.value = error;
            renderError.value = error.status === 422 ? 'Há campos por corrigir' : 'Não foi possível atualizar';
        }
    } finally {
        if (run === renderRun) {
            rendering.value = false;
        }
    }
}

/** A new signed preview link (they last 30 minutes), without touching the draft. */
async function refreshPreviewUrl() {
    try {
        const fresh = await getPage(siteId.value, pageId.value);
        editor.state.page.preview_url = fresh.preview_url;
    } catch (error) {
        notify(error.message, 'error');
    }
}

/* Unsaved work is kept in this browser until it is saved. */
const draftKey = computed(() => `cms:page-draft:${pageId.value}`);
const localDraft = ref(null);

watch(
    () => page.value && editor.dirty.value && JSON.stringify(editor.snapshot()),
    (json) => {
        if (json) {
            localStorage.setItem(draftKey.value, JSON.stringify({ at: new Date().toISOString(), page: JSON.parse(json) }));
        }
    },
);

function recoverDraft() {
    const draft = localDraft.value.page;
    editor.state.past.push(JSON.parse(JSON.stringify(editor.snapshot())));
    Object.assign(editor.state.page, draft);
    localDraft.value = null;
}

function discardDraft() {
    localStorage.removeItem(draftKey.value);
    localDraft.value = null;
}

async function save(extra = {}) {
    busy.value = true;
    validation.value = null;
    try {
        const saved = await savePage(siteId.value, pageId.value, { ...editor.snapshot(), ...extra });
        Object.assign(editor.state.page, { status: saved.status, path: saved.path, published_at: saved.published_at, url: saved.url, updated_at: saved.updated_at });
        editor.markSaved();
        localStorage.removeItem(draftKey.value);
        savedAt.value = new Intl.DateTimeFormat('pt-PT', { timeStyle: 'short' }).format(new Date());
        notify(extra.status === 'published' ? 'Página publicada.' : 'Página gravada.');
    } catch (error) {
        validation.value = error;
        notify(error.status === 422 ? 'Há campos por corrigir.' : error.message, 'error');
    } finally {
        busy.value = false;
    }
}

function publish() {
    return save({ status: 'published' });
}

function onKeydown(event) {
    const mod = event.metaKey || event.ctrlKey;
    const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target.tagName) || event.target.isContentEditable;
    if (mod && event.key.toLowerCase() === 's') {
        event.preventDefault();
        if (editor.dirty.value && canEdit.value) {
            save();
        }
    } else if (mod && event.key.toLowerCase() === 'z' && !typing) {
        event.preventDefault();
        event.shiftKey ? editor.redo() : editor.undo();
    } else if (event.key === 'Escape' && !typing) {
        editor.state.selectedId = null;
    }
}

function onBeforeUnload(event) {
    if (editor.dirty.value) {
        event.preventDefault();
    }
}

onBeforeRouteLeave(() => !editor.dirty.value || window.confirm('Há alterações por gravar. Sair mesmo assim?'));

onMounted(async () => {
    window.addEventListener('keydown', onKeydown);
    window.addEventListener('beforeunload', onBeforeUnload);
    try {
        const [blocks, pages, loaded] = await Promise.all([listBlocks(), listPages(siteId.value), getPage(siteId.value, pageId.value)]);
        catalog.value = blocks;
        allPages.value = pages;
        editor.load(loaded);
        const stored = JSON.parse(localStorage.getItem(draftKey.value) ?? 'null');
        if (stored && (!loaded.updated_at || stored.at > loaded.updated_at)) {
            localDraft.value = stored;
        }
        render();
    } catch (error) {
        loadError.value = error.status === 404 ? 'Esta página não existe.' : error.message;
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
    window.removeEventListener('beforeunload', onBeforeUnload);
    clearTimeout(renderTimer);
});
</script>
