<template>
    <div class="flex h-dvh flex-col overflow-hidden bg-canvas">
        <header class="flex h-14 shrink-0 items-center gap-3 border-b border-line bg-surface px-2 lg:grid lg:h-12 lg:grid-cols-[1fr_auto_1fr]">
            <div class="flex min-w-0 flex-1 items-center gap-2">
                <RouterLink :to="{ name: 'pages', params: { siteId } }" class="btn btn-ghost btn-icon shrink-0 text-muted" title="Voltar às páginas" aria-label="Voltar às páginas"><Icon name="arrowLeft" /></RouterLink>
                <span class="h-5 w-px bg-line max-lg:hidden"></span>
                <div v-if="page" class="flex min-w-0 items-baseline gap-2 pl-1 max-lg:flex-col max-lg:gap-0 max-lg:pl-0">
                    <span class="truncate text-[13.5px] font-semibold max-lg:max-w-full max-lg:text-[15px]">{{ page.title || 'Sem título' }}</span>
                    <span class="tag truncate max-lg:hidden">{{ page.path }}</span>
                    <StatusDot :entry="page" page class="shrink-0 lg:hidden" />
                </div>
                <StatusDot v-if="page" :entry="page" page class="ml-1 shrink-0 max-lg:hidden" />
            </div>

            <div class="flex items-center gap-1 max-lg:hidden">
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
                <button type="button" class="btn btn-ghost btn-icon text-muted max-lg:hidden" :title="isDark ? 'Modo claro' : 'Modo escuro'" :aria-label="isDark ? 'Mudar para modo claro' : 'Mudar para modo escuro'" @click="setTheme(isDark ? 'light' : 'dark')">
                    <Icon :name="isDark ? 'sun' : 'moon'" />
                </button>
                <a v-if="live" :href="page.url ?? page.path" target="_blank" rel="noopener" class="btn btn-ghost btn-icon text-muted max-lg:hidden" title="Ver no site" aria-label="Ver no site"><Icon name="external" /></a>
                <MenuButton v-if="page" label="Mais ações da página" :items="pageActions" />
                <template v-if="canEdit">
                    <button type="button" class="btn max-lg:hidden" :disabled="busy || !editor.dirty.value" @click="save()">Gravar</button>
                    <button type="button" class="btn btn-primary max-lg:hidden" :disabled="!page || busy" @click="publish">{{ publishLabel }}</button>
                </template>
                <span v-else-if="page" class="pr-2 text-xs text-muted">Só leitura</span>
            </div>
        </header>

        <!-- Below 1024 px the three panels take turns, behind these tabs. -->
        <div v-if="page" role="tablist" aria-label="Partes do editor" class="flex shrink-0 border-b border-line bg-surface px-2 lg:hidden" @keydown="onPanelTabKeydown">
            <button
                v-for="tab in PANELS"
                :id="`panel-tab-${tab.value}`"
                :key="tab.value"
                type="button"
                role="tab"
                class="-mb-px h-11 flex-1 border-b-2 text-[14px] font-medium transition-colors"
                :class="panel === tab.value ? 'border-ink text-ink' : 'border-transparent text-muted'"
                :aria-selected="panel === tab.value ? 'true' : 'false'"
                :aria-controls="`panel-${tab.value}`"
                :tabindex="panel === tab.value ? 0 : -1"
                @click="panel = tab.value"
            >
                {{ tab.label }}
            </button>
        </div>

        <div v-if="scheduled" class="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-2 border-b border-line bg-subtle px-4 py-2 text-[13px]" role="status">
            <Icon name="clock" :size="15" class="text-accent" />
            <span class="min-w-0 flex-1 max-sm:basis-[calc(100%-2.25rem)]">Agendada para <span class="font-medium">{{ formatLong(page.published_at) }}</span>. Até lá, o site não mostra esta página.</span>
            <template v-if="canEdit">
                <button type="button" class="btn h-7" :disabled="busy" @click="openSchedule">Mudar data</button>
                <button type="button" class="btn btn-ghost h-7" :disabled="busy" @click="unpublish">Cancelar agendamento</button>
            </template>
        </div>

        <div v-if="page?.draft && live" class="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-2 border-b border-line bg-subtle px-4 py-2 text-[13px]" role="status">
            <Icon name="history" :size="15" class="text-accent" />
            <span class="min-w-0 flex-1 max-sm:basis-[calc(100%-2.25rem)]">
                Alterações gravadas {{ page.draft.saved_at ? formatTime(page.draft.saved_at) : '' }}, ainda por publicar. O site mostra a versão publicada até carregar em
                «{{ publishLabel }}».
            </span>
            <button v-if="canEdit" type="button" class="btn btn-ghost h-7" :disabled="busy" @click="discardServerDraft">Descartar alterações</button>
        </div>

        <div v-if="localDraft" class="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-2 border-b border-notice-line bg-notice px-4 py-2 text-[13px]">
            <Icon name="clock" :size="15" class="text-warn" />
            <span class="min-w-0 flex-1 max-sm:basis-[calc(100%-2.25rem)]">Este navegador tem alterações a esta página que não foram gravadas ({{ formatDate(localDraft.at) }}).</span>
            <button type="button" class="btn h-7" @click="recoverDraft">Recuperar</button>
            <button type="button" class="btn btn-ghost h-7" @click="discardDraft">Descartar</button>
        </div>

        <div v-if="page" class="grid min-h-0 flex-1 grid-cols-1 lg:grid-cols-[280px_minmax(0,1fr)_340px]">
            <aside id="panel-structure" v-bind="panelAttrs('structure')" class="flex min-h-0 flex-col border-line bg-surface lg:border-r" :class="panelClass('structure')">
                <div role="tablist" class="flex shrink-0 gap-4 border-b border-line px-4 max-lg:hidden">
                    <button
                        v-for="tab in TABS"
                        :key="tab.value"
                        type="button"
                        role="tab"
                        class="-mb-px h-10 border-b-2 text-[13px] font-medium transition-colors pointer-coarse:h-11"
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
                            :readonly="!canEdit"
                            @select="selectFromList"
                            @move="editor.moveBlock"
                            @duplicate="editor.duplicateBlock"
                            @toggle-hidden="editor.toggleHidden"
                        />
                        <div v-if="!page.blocks.length" class="flex flex-col items-center gap-2 px-4 py-10 text-center text-[13px] text-muted">
                            <Icon name="layers" :size="20" class="text-faint" />
                            A página ainda não tem blocos.
                        </div>
                        <button v-if="canEdit" type="button" class="btn mt-2 w-full border-dashed text-muted" @click="openCatalog(null)"><Icon name="plus" :size="14" /> Adicionar bloco</button>
                    </template>
                    <div v-else class="p-2">
                        <button type="button" class="btn btn-ghost -mt-1 mb-2 -ml-2 text-muted lg:hidden" @click="leftTab = 'structure'"><Icon name="arrowLeft" :size="14" /> Voltar à estrutura</button>
                        <p v-if="insertAt !== null" class="mb-3 flex items-center gap-1.5 text-xs text-muted">
                            <Icon name="corner" :size="13" /> Entra a seguir a «{{ labels[page.blocks[insertAt - 1]?.id] }}»
                        </p>
                        <BlockCatalog :catalog="catalog" @pick="add" />
                    </div>
                </div>
            </aside>

            <section id="panel-preview" v-bind="panelAttrs('preview')" class="relative flex min-h-0 min-w-0 flex-col" :class="panelClass('preview')">
                <div class="flex h-9 shrink-0 items-center justify-between gap-2 px-5 text-xs text-muted max-lg:h-auto max-lg:min-h-11 max-lg:px-3">
                    <span class="flex items-center gap-1.5">
                        <span class="size-1.5 rounded-full" :class="rendering ? 'animate-pulse bg-accent' : renderError ? 'bg-danger' : 'bg-ok'"></span>
                        {{ rendering ? 'A atualizar…' : renderError ? renderError : editor.dirty.value ? 'Pré-visualização ao vivo · ainda não gravado' : 'Pré-visualização ao vivo' }}
                    </span>
                    <div role="group" aria-label="Largura da pré-visualização" class="flex shrink-0 rounded-ui bg-hover p-0.5 lg:hidden">
                        <button
                            v-for="d in DEVICES"
                            :key="d.value"
                            type="button"
                            class="flex h-7 w-8 items-center justify-center rounded-[4px] transition-colors pointer-coarse:size-11"
                            :class="device === d.value ? 'bg-surface text-ink shadow-[0_1px_2px_rgb(0_0_0/0.1)]' : 'text-muted'"
                            :title="d.label"
                            :aria-label="d.label"
                            :aria-pressed="device === d.value"
                            @click="device = d.value"
                        >
                            <Icon :name="d.value" :size="15" />
                        </button>
                    </div>
                </div>
                <div class="min-h-0 flex-1 px-5 pb-5 max-lg:px-2 max-lg:pb-2">
                    <PreviewFrame
                        :preview-url="page.preview_url ?? null"
                        :html="html"
                        :selected-id="editor.state.selectedId"
                        :labels="labels"
                        :device="device"
                        :is-first="selectedIndex === 0"
                        :is-last="selectedIndex === page.blocks.length - 1"
                        :readonly="!canEdit"
                        @select="select"
                        @move="(delta) => editor.moveBlock(editor.state.selectedId, selectedIndex + delta)"
                        @duplicate="editor.duplicateBlock(editor.state.selectedId)"
                        @remove="editor.removeBlock(editor.state.selectedId)"
                        @insert="openCatalog(selectedIndex + 1)"
                        @retry="refreshPreviewUrl"
                    />
                </div>
            </section>

            <aside id="panel-content" v-bind="panelAttrs('content')" class="flex min-h-0 flex-col border-line bg-surface lg:border-l" :class="panelClass('content')">
                <template v-if="selectedBlock">
                    <div class="flex shrink-0 items-start gap-2 border-b border-line px-4 py-3">
                        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span class="flex items-center gap-2 text-[13.5px] font-semibold">{{ selectedDefinition?.name ?? selectedBlock.type }}<span class="tag">{{ selectedBlock.type }}</span></span>
                            <span v-if="selectedDefinition?.description" class="text-xs text-muted">{{ selectedDefinition.description }}</span>
                        </div>
                        <button type="button" class="btn btn-ghost btn-icon -mr-1 text-muted" title="Fechar (Esc)" aria-label="Fechar bloco" @click="editor.state.selectedId = null"><Icon name="x" /></button>
                    </div>
                    <fieldset :disabled="!canEdit" class="flex min-h-0 min-w-0 flex-1 flex-col gap-4 overflow-y-auto px-4 py-4">
                        <FieldInput
                            v-for="field in (selectedDefinition?.fields ?? []).filter((item) => isShown(item, selectedBlock.data))"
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
                    <div v-if="canEdit" class="flex shrink-0 items-center justify-between border-t border-line px-4 py-2.5">
                        <button type="button" class="btn btn-ghost h-7 px-2 text-muted" @click="editor.toggleHidden(selectedBlock.id)">
                            <Icon :name="selectedBlock.hidden ? 'eye' : 'eyeOff'" :size="14" /> {{ selectedBlock.hidden ? 'Mostrar' : 'Esconder' }}
                        </button>
                        <button type="button" class="btn btn-ghost btn-danger h-7 px-2" @click="editor.removeBlock(selectedBlock.id)"><Icon name="trash" :size="14" /> Apagar bloco</button>
                    </div>
                </template>

                <template v-else>
                    <div class="flex shrink-0 flex-col gap-0.5 border-b border-line px-4 py-3">
                        <span class="text-[13.5px] font-semibold">Página</span>
                        <span class="text-xs text-muted">Escolha um bloco na pré-visualização para o editar.</span>
                    </div>
                    <fieldset :disabled="!canEdit" class="flex min-h-0 min-w-0 flex-1 flex-col gap-4 overflow-y-auto px-4 py-4">
                        <label class="label">
                            Título
                            <input :value="page.title" class="input" @input="editor.setPage('title', $event.target.value)" />
                            <ErrorText :message="validation?.field('title')" />
                        </label>
                        <label class="label">
                            Endereço
                            <span class="flex items-center rounded-ui border border-control focus-within:border-accent focus-within:ring-2 focus-within:ring-accent/15">
                                <span class="truncate pl-2.5 font-mono text-xs text-muted">{{ parentPath }}/</span>
                                <input :value="page.slug" autocomplete="off" autocapitalize="off" spellcheck="false" class="min-w-0 flex-1 bg-transparent py-[7px] pr-2.5 font-mono text-[13px] outline-none" :disabled="page.path === '/'" @input="editor.setPage('slug', slugify($event.target.value, '-'))" />
                            </span>
                            <span v-if="page.path === '/'" class="hint">Esta é a página inicial. Para escolher outra, abra-a e use «Tornar página inicial» no menu ⋯.</span>
                            <span v-else class="hint">Para fazer desta a página inicial, use «Tornar página inicial» no menu ⋯ desta página.</span>
                            <ErrorText :message="validation?.field('slug')" />
                        </label>
                        <label class="label">
                            Página-mãe
                            <select :value="page.parent_id ?? ''" class="input" :disabled="page.path === '/'" @change="editor.setPage('parent_id', $event.target.value || null)">
                                <option value="">Nenhuma (primeiro nível)</option>
                                <option v-for="p in parentOptions" :key="p.id" :value="p.id">{{ p.path }} · {{ p.title }}</option>
                            </select>
                            <ErrorText :message="validation?.field('parent_id')" />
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
                                <ErrorText :message="validation?.field('seo.title')" />
                            </label>
                            <label class="label">
                                <span class="flex justify-between">Descrição <span class="hint" :class="(page.seo.description ?? '').length > 160 ? 'text-warn' : ''">{{ (page.seo.description ?? '').length }}/160</span></span>
                                <textarea :value="page.seo.description" rows="3" class="input leading-normal" @input="editor.setSeo('description', $event.target.value)"></textarea>
                                <ErrorText :message="validation?.field('seo.description')" />
                            </label>
                            <div class="flex flex-col gap-1.5">
                                <span class="text-[13px] font-medium">Imagem de partilha</span>
                                <span class="hint">Aparece quando a página é partilhada nas redes sociais. Sem imagem, vale a das Definições do site.</span>
                                <MediaPicker :model-value="page.seo.image ?? null" :site-id="siteId" accept="image" @update:model-value="editor.setSeo('image', $event)" />
                                <ErrorText :message="validation?.field('seo.image')" />
                            </div>
                            <label class="flex items-center gap-2 text-[13px]">
                                <input type="checkbox" :checked="page.seo.noindex" class="size-4 accent-accent" @change="editor.setSeo('noindex', $event.target.checked)" />
                                Esconder dos motores de busca
                            </label>
                        </div>
                    </fieldset>
                </template>
            </aside>
        </div>

        <!-- Below 1024 px: undo, redo, save and publish at the bottom, where the thumb reaches. -->
        <div v-if="page && canEdit" class="flex shrink-0 items-center gap-1 border-t border-line bg-surface px-2 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] lg:hidden">
            <button type="button" class="btn btn-ghost btn-icon" aria-label="Desfazer" :disabled="!editor.state.past.length" @click="editor.undo"><Icon name="undo" /></button>
            <button type="button" class="btn btn-ghost btn-icon" aria-label="Refazer" :disabled="!editor.state.future.length" @click="editor.redo"><Icon name="redo" /></button>
            <span class="min-w-0 flex-1 truncate px-1 text-[13px] text-muted" aria-live="polite">{{ saveLabelShort }}</span>
            <button type="button" class="btn" :disabled="busy || !editor.dirty.value" @click="save()">Gravar</button>
            <button type="button" class="btn btn-primary" :disabled="busy" @click="publish">{{ scheduled ? 'Publicar já' : live ? 'Publicar alterações' : 'Publicar' }}</button>
        </div>

        <div v-else-if="!page" class="flex flex-1 items-center justify-center text-[13px]" :class="loadError ? 'text-danger' : 'text-muted'" :role="loadError ? 'alert' : null">{{ loadError || 'A abrir a página…' }}</div>

        <Modal v-if="scheduling" ref="scheduleModal" :title="scheduled ? 'Mudar a data de publicação' : 'Agendar publicação'" @close="scheduling = false" @submit="schedule">
            <label class="label">
                Data e hora
                <input v-model="scheduleAt" type="datetime-local" class="input font-mono text-[13px]" :min="toLocalInput(new Date())" required />
                <span class="hint">Na hora deste computador. A página fica no site a partir daí; até lá, só a vê aqui no painel.</span>
            </label>
            <p v-if="live" class="text-[13px] text-warn">A página está no site: ao agendar, sai do site até essa data.</p>
            <p v-if="editor.dirty.value" class="text-[13px] text-muted">As alterações por gravar são gravadas ao agendar.</p>
            <ErrorText :message="scheduleError" />
            <template #footer>
                <button type="button" class="btn" @click="scheduleModal?.close()">Cancelar</button>
                <button type="submit" class="btn btn-primary" :disabled="busy || !scheduleAt">Agendar</button>
            </template>
        </Modal>

        <Modal v-if="showRevisions" ref="revisionsModal" title="Versões da página" @close="showRevisions = false" @submit="revisionsModal?.close()">
            <p class="-mt-1 text-[13px] text-muted">Cada gravação guarda uma versão (as últimas 50). Repor uma versão traz de volta o título, os blocos e o SEO{{ live ? ', e muda já o site' : '' }}.</p>
            <p v-if="revisionsError" class="text-[13px] text-danger" role="alert">{{ revisionsError }}</p>
            <p v-else-if="!revisions" class="text-[13px] text-muted">A carregar as versões…</p>
            <ol v-else class="-mx-5 max-h-[55vh] overflow-y-auto border-t border-line">
                <li v-for="(revision, index) in revisions" :key="revision.id" class="flex items-center gap-3 border-b border-line px-5 py-2.5 last:border-b-0">
                    <span class="flex min-w-0 flex-1 flex-col leading-tight">
                        <span class="text-[13px] font-medium">{{ formatDate(revision.created_at) }}</span>
                        <span class="truncate text-xs text-muted">{{ revision.user?.name ?? 'Sistema' }} · {{ PAGE_STATUS_LABELS[revision.status] ?? revision.status }} · {{ revision.title }}</span>
                    </span>
                    <span v-if="index === 0" class="tag">atual</span>
                    <button v-else-if="canEdit" type="button" class="btn h-7" :disabled="busy" @click="restore(revision)">Repor</button>
                </li>
                <li v-if="!revisions.length" class="px-5 py-6 text-center text-[13px] text-muted">Ainda não há versões.</li>
            </ol>
            <template #footer>
                <button type="button" class="btn" @click="revisionsModal?.close()">Fechar</button>
            </template>
        </Modal>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, provide, ref, watch } from 'vue';
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router';
import ErrorText from '../components/ErrorText.vue';
import FieldInput from '../components/FieldInput.vue';
import MediaPicker from '../components/MediaPicker.vue';
import StatusDot from '../components/StatusDot.vue';
import Icon from '../components/ui/Icon.vue';
import MenuButton from '../components/ui/MenuButton.vue';
import Modal from '../components/ui/Modal.vue';
import { FIELDS_READONLY, isShown } from '../fieldTypes';
import BlockCatalog from '../page-builder/BlockCatalog.vue';
import { createEditor } from '../page-builder/editorState';
import {
    deletePage,
    discardPageDraft,
    duplicatePage,
    editablePage,
    getPage,
    isLive,
    isScheduled,
    listBlocks,
    listPageRevisions,
    listPages,
    makeHomePage,
    renderPreview,
    restorePageRevision,
    savePage,
} from '../page-builder/pagesApi';
import PreviewFrame from '../page-builder/PreviewFrame.vue';
import StructureList from '../page-builder/StructureList.vue';
import { can, formatDate, notify, PAGE_STATUS_LABELS, session } from '../session';
import { slugify } from '../text';
import { setTheme, theme } from '../theme';

const DEVICES = [
    { value: 'desktop', label: 'Computador' },
    { value: 'tablet', label: 'Tablet (768 px)' },
    { value: 'phone', label: 'Telemóvel (390 px)' },
];
/** The editor's three parts, as tabs below 1024 px. */
const PANELS = [
    { value: 'structure', label: 'Estrutura' },
    { value: 'content', label: 'Conteúdo' },
    { value: 'preview', label: 'Pré-visualização' },
];
const TABS = [
    { value: 'structure', label: 'Estrutura' },
    { value: 'add', label: 'Adicionar' },
];
const RENDER_DELAY_MS = 300;
const CLOCK_MS = 30_000;
const LONG_DATE = new Intl.DateTimeFormat('pt-PT', { dateStyle: 'full', timeStyle: 'short' });
const isDark = computed(() => theme.value === 'dark' || (theme.value === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches));

const route = useRoute();
const router = useRouter();
const siteId = computed(() => route.params.siteId);
const pageId = computed(() => route.params.pageId);
const canEdit = computed(() => can(siteId.value, 'edit'));
provide(FIELDS_READONLY, computed(() => !canEdit.value));
const site = computed(() => session.sites.find((s) => s.id === siteId.value));
const siteDomain = computed(() => site.value?.domains?.[0] ?? 'www.exemplo.pt');

const editor = createEditor({ readonly: () => !canEdit.value });
const page = computed(() => editor.state.page);
const catalog = ref([]);
const allPages = ref([]);
const loadError = ref(null);
const busy = ref(false);
const savedAt = ref(null);
const validation = ref(null);

/*
 * Below 1024 px one panel shows at a time; on a phone the preview starts at the phone's width
 * (and at the tablet's on a tablet). Above, the three sit side by side and "panel" is unused.
 */
const narrowQuery = window.matchMedia('(width < 64rem)');
const narrow = ref(narrowQuery.matches);
const onNarrow = (event) => (narrow.value = event.matches);
const panel = ref('structure');
const device = ref(window.matchMedia('(width < 48rem)').matches ? 'phone' : narrow.value ? 'tablet' : 'desktop');
const leftTab = ref('structure');
const insertAt = ref(null);

/** Null until the server draws the draft; someone who may only read sees the saved page from the preview link. */
const html = ref(null);
const rendering = ref(false);
const renderError = ref(null);

const selectedBlock = editor.selected;
const selectedIndex = computed(() => page.value?.blocks.findIndex((b) => b.id === editor.state.selectedId) ?? -1);
const selectedDefinition = computed(() => catalog.value.find((d) => d.type === selectedBlock.value?.type));
const labels = computed(() => Object.fromEntries((page.value?.blocks ?? []).map((b) => [b.id, catalog.value.find((d) => d.type === b.type)?.name ?? b.type])));

const parentOptions = computed(() => allPages.value.filter((p) => p.id !== pageId.value && p.path !== '/' && !p.path.startsWith(`${page.value?.path}/`)));
const parentPath = computed(() => allPages.value.find((p) => p.id === page.value?.parent_id)?.path ?? '');

/*
 * Live or scheduled. The server's answer comes first: it sends "url" only
 * while the page is on the site. "Now" is refreshed every 30 seconds, so a
 * scheduled page turns live on screen when its time comes.
 */
const now = ref(new Date());
let clock;
const live = computed(() => !!page.value?.url || isLive(page.value, now.value));
const scheduled = computed(() => !page.value?.url && isScheduled(page.value, now.value));

const saveLabel = computed(() => {
    if (busy.value) {
        return 'A gravar…';
    }
    if (editor.dirty.value) {
        return 'Alterações por gravar';
    }
    return savedAt.value ? `Gravado às ${savedAt.value}` : 'Tudo gravado';
});

/** The same, short, for the bar at the bottom of a phone. */
const saveLabelShort = computed(() => {
    if (busy.value) {
        return 'A gravar…';
    }
    if (editor.dirty.value) {
        return 'Por gravar';
    }
    return savedAt.value ? `Gravado às ${savedAt.value}` : 'Tudo gravado';
});

const publishLabel = computed(() => {
    if (scheduled.value) {
        return 'Publicar agora';
    }
    return live.value ? 'Publicar alterações' : 'Publicar';
});

const pageActions = computed(() => {
    const editing = canEdit.value;
    const status = page.value?.status;
    return [
        ...(editing
            ? [
                  { label: scheduled.value ? 'Mudar a data de publicação…' : 'Agendar publicação…', icon: 'clock', disabled: busy.value, onSelect: openSchedule },
                  ...(status === 'published' ? [{ label: scheduled.value ? 'Cancelar agendamento' : 'Despublicar', icon: 'eyeOff', disabled: busy.value, onSelect: unpublish }] : []),
                  ...(status !== 'archived' ? [{ label: 'Arquivar', icon: 'folder', disabled: busy.value, onSelect: archive }] : []),
                  { separator: true },
              ]
            : []),
        ...(narrow.value && live.value ? [{ label: 'Ver no site', icon: 'external', onSelect: () => window.open(page.value.url ?? page.value.path, '_blank', 'noopener') }] : []),
        { label: 'Versões…', icon: 'history', onSelect: openRevisions },
        ...(editing
            ? [
                  { label: 'Duplicar página', icon: 'copy', disabled: busy.value, onSelect: duplicate },
                  ...(page.value?.path !== '/' ? [{ label: 'Tornar página inicial', icon: 'home', disabled: busy.value, onSelect: makeHome }] : []),
                  { separator: true },
                  { label: 'Apagar página', icon: 'trash', danger: true, disabled: busy.value, onSelect: remove },
              ]
            : []),
    ];
});

const formatLong = (value) => LONG_DATE.format(new Date(value));

/** A date as the value of an <input type="datetime-local">, in this computer's time. */
function toLocalInput(date) {
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}

function select(id) {
    editor.state.selectedId = id;
    leftTab.value = 'structure';
}

/** Picked in the structure list: on a narrow screen, its fields open in "Conteúdo". */
function selectFromList(id) {
    select(id);
    if (narrow.value) {
        panel.value = 'content';
    }
}

/** On a narrow screen only the chosen panel shows, as a tab panel; above 1024 px all three do. */
function panelClass(value) {
    return panel.value === value ? '' : 'max-lg:hidden';
}

function panelAttrs(value) {
    return narrow.value ? { role: 'tabpanel', 'aria-labelledby': `panel-tab-${value}` } : {};
}

/** Arrow keys move between the tabs (the ARIA tabs pattern). */
function onPanelTabKeydown(event) {
    const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
    if (!step) {
        return;
    }
    const index = PANELS.findIndex((tab) => tab.value === panel.value);
    panel.value = PANELS[(index + step + PANELS.length) % PANELS.length].value;
    nextTick(() => document.getElementById(`panel-tab-${panel.value}`)?.focus());
}

function openCatalog(at) {
    insertAt.value = at;
    leftTab.value = 'add';
}

function add(definition) {
    editor.addBlock(definition, insertAt.value);
    insertAt.value = null;
    leftTab.value = 'structure';
    if (narrow.value) {
        panel.value = 'content';
    }
}

function fieldError(handle) {
    const index = selectedIndex.value;
    return validation.value?.field(`blocks.${index}.data.${handle}`) ?? null;
}

/** Opens the block, or the page panel, where the first refused field is. Returns the block's name, if any. */
function revealFirstError(error) {
    const key = Object.keys(error.errors ?? {})[0];
    const block = page.value.blocks[Number(key?.match(/^blocks\.(\d+)/)?.[1] ?? -1)];
    if (block) {
        select(block.id);
        return labels.value[block.id];
    }
    if (key) {
        editor.state.selectedId = null;
    }
    return null;
}

/* Live preview: render the draft 300 ms after the last change. */
let renderTimer;
let renderRun = 0;
watch(
    () => page.value && JSON.stringify(page.value.blocks),
    (value) => {
        if (!value || !canEdit.value) {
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

/** When the draft was saved, for its notice: "às 14:05" today, "a 17/12/26, às 14:05" on another day. */
function formatTime(value) {
    const date = new Date(value);
    const time = new Intl.DateTimeFormat('pt-PT', { timeStyle: 'short' }).format(date);
    if (new Date().toDateString() === date.toDateString()) {
        return `às ${time}`;
    }
    return `a ${new Intl.DateTimeFormat('pt-PT', { dateStyle: 'short' }).format(date)}, às ${time}`;
}

/** Forgets the changes kept by "Gravar" on this live page; the editor shows the published page again. */
async function discardServerDraft() {
    const lost = editor.dirty.value ? ' As alterações por gravar também se perdem.' : '';
    if (!window.confirm(`Descartar as alterações por publicar? A página volta a ser a que o site mostra.${lost}`)) {
        return;
    }
    busy.value = true;
    try {
        const fresh = await discardPageDraft(siteId.value, pageId.value, page.value.edit_version);
        editor.load({ ...fresh, preview_url: page.value.preview_url });
        localStorage.removeItem(draftKey.value);
        localDraft.value = null;
        validation.value = null;
        notify('Alterações descartadas.');
        render();
    } catch (error) {
        conflictOr(error);
    } finally {
        busy.value = false;
    }
}

/**
 * Someone else saved the page after it was opened (409): keeps the unsaved changes in this browser, dated now, so the
 * notice "Este navegador tem alterações…" offers them again after reloading. Any other error is just shown.
 */
function conflictOr(error) {
    if (error.status !== 409) {
        notify(error.message, 'error');
        return;
    }
    if (canEdit.value && page.value && editor.dirty.value) {
        localStorage.setItem(draftKey.value, JSON.stringify({ at: new Date().toISOString(), page: editor.snapshot() }));
    }
    notify(error.message, 'error', 10000);
}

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

/**
 * Status, address, dates and the server's draft as the server stored them. Leaves the editor's title, blocks and
 * SEO alone.
 */
function applySaved(saved) {
    Object.assign(editor.state.page, {
        status: saved.status,
        path: saved.path,
        published_at: saved.published_at,
        url: saved.url,
        updated_at: saved.updated_at,
        edit_version: saved.edit_version,
        draft: saved.draft,
    });
    now.value = new Date();
}

/** Saves the draft, plus any status or date in `extra`. True when it worked. */
async function save(extra = {}) {
    busy.value = true;
    validation.value = null;
    try {
        // edit_version: if someone else saved the page since it was opened, the server answers 409 and nothing is lost.
        const saved = await savePage(siteId.value, pageId.value, { ...editor.snapshot(), edit_version: page.value.edit_version, ...extra });
        applySaved(saved);
        editor.markSaved();
        localStorage.removeItem(draftKey.value);
        savedAt.value = new Intl.DateTimeFormat('pt-PT', { timeStyle: 'short' }).format(new Date());
        if (extra.status !== 'published') {
            // On a live page "Gravar" keeps the changes aside: the site changes with "Publicar alterações".
            notify(saved.draft ? 'Alterações gravadas. O site só muda quando carregar em «Publicar alterações».' : 'Página gravada.', 'ok', saved.draft ? 6000 : 4000);
        } else {
            notify(isScheduled(saved) ? `Publicação agendada para ${formatLong(saved.published_at)}.` : 'Página publicada.');
        }
        return true;
    } catch (error) {
        validation.value = error;
        if (error.status === 409) {
            conflictOr(error);
        } else if (error.status === 422) {
            const block = revealFirstError(error);
            notify(block ? `Há campos por corrigir no bloco «${block}».` : 'Há campos por corrigir.', 'error');
        } else {
            notify(error.message, 'error');
        }
        return false;
    } finally {
        busy.value = false;
    }
}

function publish() {
    // With a date still to come the page would only be scheduled; an empty date tells the server "now".
    const future = !page.value.url && page.value.published_at && new Date(page.value.published_at) > new Date();
    return save(future ? { status: 'published', published_at: null } : { status: 'published' });
}

/**
 * Takes the page off the site, or archives it, sending only the status: a
 * draft with a field still to fix never keeps a page online.
 */
async function changeStatus(status, question, done) {
    if (question && !window.confirm(question)) {
        return;
    }
    busy.value = true;
    try {
        applySaved(await savePage(siteId.value, pageId.value, { status, edit_version: page.value.edit_version }));
        notify(done);
    } catch (error) {
        conflictOr(error);
    } finally {
        busy.value = false;
    }
}

function unpublish() {
    if (scheduled.value) {
        return changeStatus('draft', null, 'Agendamento cancelado. A página voltou a rascunho.');
    }
    return changeStatus('draft', 'Despublicar esta página? Sai do site e volta a rascunho.', 'Página despublicada. Voltou a rascunho.');
}

function archive() {
    const question = live.value || scheduled.value ? 'Arquivar esta página? Sai do site.' : null;
    return changeStatus('archived', question, 'Página arquivada.');
}

/* Scheduling: published, with a date still to come. */
const scheduling = ref(false);
const scheduleModal = ref(null);
const scheduleAt = ref('');
const scheduleError = ref(null);

function openSchedule() {
    const current = page.value.published_at && new Date(page.value.published_at) > new Date() ? new Date(page.value.published_at) : null;
    const nextHour = new Date();
    nextHour.setHours(nextHour.getHours() + 1, 0, 0, 0);
    scheduleAt.value = toLocalInput(current ?? nextHour);
    scheduleError.value = null;
    scheduling.value = true;
}

async function schedule() {
    const at = new Date(scheduleAt.value);
    if (Number.isNaN(at.getTime()) || at <= new Date()) {
        scheduleError.value = 'Escolha uma data e uma hora no futuro.';
        return;
    }
    scheduleError.value = null;
    if (await save({ status: 'published', published_at: at.toISOString() })) {
        scheduleModal.value?.close();
    } else {
        scheduleError.value = validation.value?.field('published_at') ?? (validation.value?.status === 422 ? 'Há campos por corrigir na página.' : validation.value?.message);
    }
}

/* Versions: every save keeps one; restoring one saves it again as the newest. */
const showRevisions = ref(false);
const revisionsModal = ref(null);
const revisions = ref(null);
const revisionsError = ref(null);

async function openRevisions() {
    revisions.value = null;
    revisionsError.value = null;
    showRevisions.value = true;
    try {
        revisions.value = await listPageRevisions(siteId.value, pageId.value);
    } catch (error) {
        revisionsError.value = `Não foi possível carregar as versões: ${error.message}`;
    }
}

async function restore(revision) {
    const lost = editor.dirty.value ? ' As alterações por gravar perdem-se.' : '';
    const online = live.value ? ' A página está publicada: a versão fica por publicar até carregar em «Publicar alterações».' : '';
    if (!window.confirm(`Repor a versão de ${formatDate(revision.created_at)}?${lost}${online} A versão atual fica no histórico.`)) {
        return;
    }
    busy.value = true;
    try {
        const restored = await restorePageRevision(siteId.value, pageId.value, revision.id, page.value.edit_version);
        // Keep the open preview link, so the iframe does not reload.
        editor.load({ ...editablePage(restored), preview_url: page.value.preview_url });
        localStorage.removeItem(draftKey.value);
        localDraft.value = null;
        validation.value = null;
        revisionsModal.value?.close();
        notify('Versão reposta.');
        render();
    } catch (error) {
        conflictOr(error);
    } finally {
        busy.value = false;
    }
}

/* Duplicate and delete leave this page: the "unsaved changes" question was already asked, or does not apply. */
let leaving = false;

async function duplicate() {
    if (editor.dirty.value && !window.confirm('Há alterações por gravar. A cópia leva só o que está gravado; as alterações ficam guardadas neste navegador. Continuar?')) {
        return;
    }
    busy.value = true;
    try {
        const copy = await duplicatePage(siteId.value, pageId.value);
        notify('Página duplicada. A cópia está em rascunho.');
        leaving = true;
        await router.push({ name: 'page.edit', params: { siteId: siteId.value, pageId: copy.id } });
    } catch (error) {
        notify(error.message, 'error');
    } finally {
        busy.value = false;
    }
}

/** The page moves to "/"; the old home page gets an address from its title. Asks to save first, so nothing is lost. */
async function makeHome() {
    if (editor.dirty.value) {
        notify('Grave primeiro as alterações, e depois torne esta a página inicial.', 'error');
        return;
    }
    if (allPages.value.some((p) => p.parent_id === pageId.value)) {
        notify('Esta página tem subpáginas. Mova-as primeiro para a poder tornar a página inicial.', 'error');
        return;
    }
    const home = allPages.value.find((p) => p.path === '/');
    const old = home ? ` «${home.title}» deixa de ser a página inicial e passa a ter um endereço feito a partir do título.` : '';
    const notLive = live.value ? '' : ' Esta página ainda não está publicada: até a publicar, o site mostra um aviso no endereço /.';
    if (!window.confirm(`Tornar «${page.value.title}» a página inicial?${old}${notLive}`)) {
        return;
    }
    busy.value = true;
    try {
        const saved = await makeHomePage(siteId.value, pageId.value);
        notify('Esta é agora a página inicial.');
        await open(saved.id);
    } catch (error) {
        notify(error.field?.('page') || error.field?.('slug') || error.message, 'error');
    } finally {
        busy.value = false;
    }
}

async function remove() {
    if (allPages.value.some((p) => p.parent_id === pageId.value)) {
        notify('Esta página tem sub-páginas. Mova-as ou apague-as primeiro.', 'error');
        return;
    }
    const online = live.value ? ' Sai do site de imediato.' : '';
    if (!window.confirm(`Apagar a página «${page.value.title}»?${online} Fica no Caixote, de onde a pode repor.`)) {
        return;
    }
    busy.value = true;
    try {
        await deletePage(siteId.value, pageId.value);
        localStorage.removeItem(draftKey.value);
        notify('Página apagada.');
        leaving = true;
        await router.push({ name: 'pages', params: { siteId: siteId.value } });
    } catch (error) {
        notify(error.field('page') || error.message, 'error');
    } finally {
        busy.value = false;
    }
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

function confirmLeave() {
    return leaving || !editor.dirty.value || window.confirm('Há alterações por gravar. Sair mesmo assim?');
}

onBeforeRouteLeave(confirmLeave);
onBeforeRouteUpdate(confirmLeave);

/** Loads the page in the route. Runs again when the route moves to another page (a new copy, for example). */
async function open(id) {
    clearTimeout(renderTimer);
    renderRun++;
    leaving = false;
    editor.state.page = null;
    Object.assign(editor.state, { past: [], future: [], selectedId: null });
    loadError.value = null;
    validation.value = null;
    rendering.value = false;
    renderError.value = null;
    html.value = null;
    localDraft.value = null;
    savedAt.value = null;
    insertAt.value = null;
    leftTab.value = 'structure';
    panel.value = 'structure';
    showRevisions.value = false;
    scheduling.value = false;
    try {
        const [blocks, pages, loaded] = await Promise.all([catalog.value.length ? catalog.value : listBlocks(), listPages(siteId.value), getPage(siteId.value, id)]);
        if (id !== pageId.value) {
            return;
        }
        catalog.value = blocks;
        allPages.value = pages;
        editor.load(editablePage(loaded));
        const stored = canEdit.value ? JSON.parse(localStorage.getItem(draftKey.value) ?? 'null') : null;
        // The last time the server saved the page: a draft save leaves updated_at alone and keeps its own date.
        const lastSaved = Math.max(Date.parse(loaded.updated_at ?? 0) || 0, Date.parse(loaded.draft?.saved_at ?? 0) || 0);
        if (stored && Date.parse(stored.at) > lastSaved) {
            localDraft.value = stored;
        }
        // Drawing a draft is for those who edit (the server refuses the others).
        if (canEdit.value) {
            render();
        }
    } catch (error) {
        if (id === pageId.value) {
            loadError.value = error.status === 404 ? 'Esta página não existe.' : error.message;
        }
    }
}

watch(pageId, (id) => id && open(id), { immediate: true });

onMounted(() => {
    narrowQuery.addEventListener('change', onNarrow);
    window.addEventListener('keydown', onKeydown);
    window.addEventListener('beforeunload', onBeforeUnload);
    clock = setInterval(() => (now.value = new Date()), CLOCK_MS);
});

onBeforeUnmount(() => {
    narrowQuery.removeEventListener('change', onNarrow);
    window.removeEventListener('keydown', onKeydown);
    window.removeEventListener('beforeunload', onBeforeUnload);
    clearTimeout(renderTimer);
    clearInterval(clock);
});
</script>
