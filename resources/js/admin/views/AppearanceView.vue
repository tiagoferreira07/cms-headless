<template>
    <AppShell>
        <template #crumbs>
            <span>Site</span><Icon name="chevronRight" :size="12" class="text-faint" /><span class="text-ink">Aparência</span>
        </template>
        <template #actions>
            <template v-if="settings && canManage">
                <span v-if="dirty" class="text-xs text-muted max-lg:hidden">Alterações por gravar</span>
                <button v-if="dirty" type="button" class="btn max-lg:hidden" :disabled="busy" @click="discard">Descartar</button>
                <button type="button" class="btn btn-primary max-lg:hidden" :disabled="busy || !dirty" @click="save">Gravar</button>
            </template>
        </template>
        <!-- Below 1024 px, Gravar stays in the bar at the top while the screen scrolls. -->
        <template #bar>
            <button v-if="settings && canManage" type="button" class="btn btn-primary" :disabled="busy || !dirty" @click="save">Gravar</button>
        </template>

        <div class="flex w-full max-w-[1080px] flex-col gap-5">
            <div class="flex flex-col gap-1">
                <h1 class="text-[22px] font-semibold tracking-[-0.01em]">Aparência</h1>
                <p class="text-[13px] text-muted max-md:text-[14px]">Como o cabeçalho e o rodapé aparecem em todas as páginas do site.</p>
            </div>

            <p v-if="!canManage" class="text-[13px] text-muted max-md:text-[14px]">Só quem gere o site pode mudar a aparência.</p>
            <p v-else-if="loadError" class="text-[13px] text-danger" role="alert">Não foi possível carregar a aparência: {{ loadError }}</p>
            <p v-else-if="!settings" class="text-[13px] text-muted" role="status">A carregar…</p>

            <template v-if="settings && canManage">
                <div role="tablist" aria-label="Partes da aparência" class="flex gap-0.5 rounded-[10px] bg-hover p-[3px] md:gap-6 md:rounded-none md:border-b md:border-line md:bg-transparent md:p-0" @keydown="onTabKeydown">
                    <button
                        v-for="option in TABS"
                        :id="`appearance-tab-${option.value}`"
                        :key="option.value"
                        type="button"
                        role="tab"
                        class="h-[38px] flex-1 rounded-[8px] text-[15px] font-medium transition-colors md:-mb-px md:h-10 md:flex-none md:rounded-none md:border-b-2 md:text-[14px]"
                        :class="tab === option.value ? 'bg-surface text-ink shadow-[0_1px_2px_rgb(0_0_0/0.08)] md:border-ink md:bg-transparent md:shadow-none' : 'text-muted hover:text-ink md:border-transparent'"
                        :aria-selected="tab === option.value ? 'true' : 'false'"
                        aria-controls="appearance-panel"
                        :tabindex="tab === option.value ? 0 : -1"
                        @click="setTab(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>

                <div id="appearance-panel" role="tabpanel" :aria-labelledby="`appearance-tab-${tab}`" class="flex flex-col gap-5">
                    <AppearancePreview v-model:device="device" :site-id="siteId" :html="preview.html" :status="preview.status" :message="preview.message" :part="tab" @retry="refreshPreview" />

                    <!-- Cabeçalho -->
                    <template v-if="tab === 'header'">
                        <section class="card md:p-5" aria-labelledby="header-layout-title">
                            <div class="flex flex-col gap-0.5 px-4 pt-4 pb-2 md:p-0 md:pb-4">
                                <h2 id="header-layout-title" class="text-[15px] font-semibold">Forma</h2>
                                <p class="text-[13px] text-muted max-md:text-[14px]">A mesma em todas as páginas. No telemóvel, todas mostram o logótipo e o botão do menu.</p>
                            </div>
                            <div role="radiogroup" aria-labelledby="header-layout-title" class="grid md:grid-cols-[repeat(auto-fit,minmax(200px,1fr))] md:gap-3">
                                <label v-for="option in headerLayouts" :key="option.value" :class="CHOICE_CARD">
                                    <input v-model="values.header_layout" type="radio" name="header_layout" class="sr-only" :value="option.value" />
                                    <LayoutThumb kind="header" :layout="option.value" class="max-md:hidden" />
                                    <LayoutThumb kind="header" :layout="option.value" compact class="md:hidden" />
                                    <span class="flex min-w-0 flex-1 flex-col leading-snug">
                                        <span class="flex items-center justify-between gap-2">
                                            <span class="font-medium">{{ option.label }}</span>
                                            <Icon name="check" :size="16" class="invisible text-accent group-has-checked:visible max-md:hidden" />
                                        </span>
                                        <span class="text-[13px] text-muted max-md:hidden">{{ option.description }}</span>
                                        <span class="text-[13px] text-muted md:hidden">{{ option.short }}</span>
                                    </span>
                                    <span aria-hidden="true" :class="RADIO_DOT"><span class="size-2.5 rounded-full group-has-checked:bg-accent"></span></span>
                                </label>
                            </div>
                            <ErrorText class="px-4 pb-3 md:px-0 md:pb-0" :message="fieldError('header_layout')" />
                        </section>

                        <div class="grid items-start gap-5 md:grid-cols-[repeat(auto-fit,minmax(min(100%,360px),1fr))]">
                            <section class="card px-5 pt-5 pb-2 max-md:px-4 max-md:pt-4" aria-labelledby="header-behaviour-title">
                                <h2 id="header-behaviour-title" class="mb-2 text-[15px] font-semibold">Comportamento</h2>
                                <div v-for="row in BEHAVIOUR" :key="row.handle" class="flex items-center justify-between gap-4 border-t border-line py-1.5 max-md:min-h-16">
                                    <span class="flex flex-col leading-snug">
                                        <span :id="`${row.handle}-label`" class="font-medium">{{ row.title }}</span>
                                        <span :id="`${row.handle}-hint`" class="text-[13px] text-muted max-md:text-[14px]"><span class="max-md:hidden">{{ row.description }}</span><span class="md:hidden">{{ row.short }}</span></span>
                                    </span>
                                    <ToggleSwitch v-model="values[row.handle]" class="-mr-1.5" :aria-labelledby="`${row.handle}-label`" :aria-describedby="`${row.handle}-hint`" />
                                </div>
                                <p v-if="values.header_layout === 'flutuante'" class="pb-3 text-[13px] text-muted max-md:text-[14px]">A forma Flutuante fica sempre por cima da página, com a barra branca.</p>
                            </section>

                            <section class="card flex flex-col gap-3.5 p-5 max-md:p-4">
                                <div class="flex items-center justify-between gap-4">
                                    <div class="flex flex-col leading-snug">
                                        <h2 id="header_button-label" class="text-[15px] font-semibold">Botão de destaque</h2>
                                        <span id="header_button-hint" class="text-[13px] text-muted max-md:text-[14px]">Um botão ao lado do menu, para a ação mais importante do site.</span>
                                    </div>
                                    <ToggleSwitch v-model="values.header_button" class="-my-2 -mr-1.5" aria-labelledby="header_button-label" aria-describedby="header_button-hint" />
                                </div>
                                <template v-if="values.header_button">
                                    <FieldInput v-for="item in BUTTON_FIELDS" :key="item.handle" v-model="values[item.handle]" :field="labelled(item)" :site-id="siteId" :show-handle="false" :error="fieldError(item.handle)" />
                                    <p v-if="!values.header_button_label || !values.header_button_url" class="text-[13px] text-muted max-md:text-[14px]">O botão só aparece com o texto e o link preenchidos.</p>
                                </template>
                                <p v-else class="text-[13px] text-muted max-md:text-[14px]">Desligado. O menu já leva a Contactos.</p>
                            </section>

                            <section class="card flex flex-col gap-3.5 p-5 max-md:p-4">
                                <div class="flex items-center justify-between gap-4">
                                    <div class="flex flex-col leading-snug">
                                        <h2 id="announcement-label" class="text-[15px] font-semibold">Barra de aviso</h2>
                                        <span id="announcement-hint" class="text-[13px] text-muted max-md:text-[14px]">Uma frase curta por cima do cabeçalho, para uma novidade.</span>
                                    </div>
                                    <ToggleSwitch v-model="values.announcement" class="-my-2 -mr-1.5" aria-labelledby="announcement-label" aria-describedby="announcement-hint" />
                                </div>
                                <template v-if="values.announcement">
                                    <FieldInput v-model="values.announcement_text" :field="labelled({ handle: 'announcement_text', label: 'Texto' })" :site-id="siteId" :show-handle="false" :error="fieldError('announcement_text')" />
                                    <div class="grid gap-3.5 sm:grid-cols-2 sm:gap-3">
                                        <FieldInput v-for="item in ANNOUNCEMENT_LINK" :key="item.handle" v-model="values[item.handle]" :field="labelled(item)" :site-id="siteId" :show-handle="false" :error="fieldError(item.handle)" />
                                    </div>
                                    <p v-if="!values.announcement_text" class="text-[13px] text-muted max-md:text-[14px]">A barra só aparece com o texto preenchido. O link é opcional.</p>
                                </template>
                                <p v-else class="text-[13px] text-muted max-md:text-[14px]">Desligada. O site não mostra nenhuma barra.</p>
                            </section>

                            <section class="card flex flex-col gap-3.5 p-5 max-md:p-4" aria-labelledby="header-menu-title">
                                <div class="flex flex-col gap-0.5">
                                    <h2 id="header-menu-title" class="text-[15px] font-semibold">Menu e logótipo</h2>
                                    <p class="text-[13px] text-muted max-md:text-[14px]">O cabeçalho mostra as ligações do Menu do topo.</p>
                                </div>
                                <RouterLink :to="{ name: 'menus', params: { siteId }, query: { menu: 'topo' } }" :class="LINK">Mudar os links do Menu do topo →</RouterLink>
                                <FieldInput
                                    v-if="fields.logo_light"
                                    v-model="values.logo_light"
                                    :field="fields.logo_light"
                                    :site-id="siteId"
                                    :show-handle="false"
                                    hint="O logótipo normal está nas Definições. Sem logótipo, o site mostra o nome."
                                    :error="fieldError('logo_light')"
                                />
                            </section>
                        </div>
                    </template>

                    <!-- Rodapé -->
                    <template v-else>
                        <section class="card md:p-5" aria-labelledby="footer-layout-title">
                            <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3 px-4 pt-4 pb-3 md:p-0 md:pb-4">
                                <div class="flex flex-col gap-0.5">
                                    <h2 id="footer-layout-title" class="text-[15px] font-semibold">Forma</h2>
                                    <p class="text-[13px] text-muted max-md:text-[14px]">No telemóvel, as colunas ficam umas por baixo das outras.</p>
                                </div>
                                <div role="radiogroup" aria-labelledby="footer-background-label" class="flex items-center gap-2.5">
                                    <span id="footer-background-label" class="text-[13px] font-medium max-md:text-[14px]">Fundo</span>
                                    <span class="flex gap-0.5 rounded-[9px] bg-hover p-[3px]">
                                        <label
                                            v-for="option in BACKGROUNDS"
                                            :key="option.label"
                                            class="flex h-[30px] cursor-pointer items-center rounded-[7px] px-3 text-[13px] font-medium text-muted transition-colors hover:text-ink has-checked:bg-surface has-checked:text-ink has-checked:shadow-[0_1px_2px_rgb(0_0_0/0.08)] has-focus-visible:outline-2 has-focus-visible:outline-accent pointer-coarse:h-11 max-md:text-[14px]"
                                        >
                                            <input v-model="values.footer_dark" type="radio" name="footer_dark" class="sr-only" :value="option.value" />
                                            {{ option.label }}
                                        </label>
                                    </span>
                                </div>
                            </div>
                            <div role="radiogroup" aria-labelledby="footer-layout-title" class="grid md:grid-cols-[repeat(auto-fit,minmax(220px,1fr))] md:gap-3">
                                <label v-for="option in footerLayouts" :key="option.value" :class="CHOICE_CARD">
                                    <input v-model="values.footer_layout" type="radio" name="footer_layout" class="sr-only" :value="option.value" />
                                    <LayoutThumb kind="footer" :layout="option.value" :dark="!!values.footer_dark" class="max-md:hidden" />
                                    <LayoutThumb kind="footer" :layout="option.value" :dark="!!values.footer_dark" compact class="md:hidden" />
                                    <span class="flex min-w-0 flex-1 flex-col leading-snug">
                                        <span class="flex items-center justify-between gap-2">
                                            <span class="font-medium">{{ option.label }}</span>
                                            <Icon name="check" :size="16" class="invisible text-accent group-has-checked:visible max-md:hidden" />
                                        </span>
                                        <span class="text-[13px] text-muted max-md:hidden">{{ option.description }}</span>
                                        <span class="text-[13px] text-muted md:hidden">{{ option.short }}</span>
                                    </span>
                                    <span aria-hidden="true" :class="RADIO_DOT"><span class="size-2.5 rounded-full group-has-checked:bg-accent"></span></span>
                                </label>
                            </div>
                            <ErrorText class="px-4 pb-3 md:px-0 md:pb-0" :message="fieldError('footer_layout')" />
                        </section>

                        <div class="grid items-start gap-5 md:grid-cols-[repeat(auto-fit,minmax(min(100%,360px),1fr))]">
                            <section class="card p-5 max-md:p-4">
                                <fieldset class="flex flex-col">
                                    <legend class="text-[15px] font-semibold">O que mostrar</legend>
                                    <p class="mt-0.5 mb-2 text-[13px] text-muted max-md:text-[14px]">Os contactos, o horário e as redes sociais vêm das Definições.</p>
                                    <label v-for="handle in FOOTER_SHOW" :key="handle" class="flex min-h-10 cursor-pointer items-center gap-2.5 pointer-coarse:min-h-11">
                                        <input v-model="values[handle]" type="checkbox" class="size-4 shrink-0 accent-accent" />
                                        {{ fields[handle]?.label ?? handle }}
                                    </label>
                                </fieldset>
                                <div class="mt-2 flex flex-wrap gap-x-5">
                                    <RouterLink :to="{ name: 'settings', params: { siteId }, hash: '#contacts' }" :class="LINK">Mudar os contactos nas Definições →</RouterLink>
                                    <RouterLink :to="{ name: 'menus', params: { siteId }, query: { menu: 'rodape' } }" :class="LINK">Mudar o Menu do rodapé →</RouterLink>
                                </div>
                            </section>

                            <section class="card flex flex-col gap-3.5 p-5 max-md:p-4" aria-labelledby="footer-cta-title">
                                <div class="flex flex-col gap-0.5">
                                    <h2 id="footer-cta-title" class="text-[15px] font-semibold">Chamada para contacto</h2>
                                    <p class="text-[13px] text-muted max-md:text-[14px]">
                                        {{ values.footer_layout === 'grande' ? 'Abre o rodapé, por cima das colunas.' : 'Só aparece na forma Grande. Pode deixá-la preparada.' }}
                                    </p>
                                </div>
                                <FieldInput v-for="item in CTA_TEXT" :key="item.handle" v-model="values[item.handle]" :field="labelled(item)" :site-id="siteId" :show-handle="false" :error="fieldError(item.handle)" />
                                <div class="grid gap-3.5 sm:grid-cols-2 sm:gap-3">
                                    <FieldInput v-for="item in CTA_BUTTON" :key="item.handle" v-model="values[item.handle]" :field="labelled(item)" :site-id="siteId" :show-handle="false" :error="fieldError(item.handle)" />
                                </div>
                                <p v-if="values.footer_layout === 'grande' && !values.footer_cta_title" class="text-[13px] text-muted max-md:text-[14px]">Sem título, a chamada não aparece.</p>
                            </section>
                        </div>
                    </template>
                </div>
            </template>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import { errorMessage } from '../api';
import AppearancePreview from '../components/AppearancePreview.vue';
import AppShell from '../components/AppShell.vue';
import ErrorText from '../components/ErrorText.vue';
import FieldInput from '../components/FieldInput.vue';
import LayoutThumb from '../components/LayoutThumb.vue';
import Icon from '../components/ui/Icon.vue';
import ToggleSwitch from '../components/ui/ToggleSwitch.vue';
import { getSettings, previewAppearance, saveSettings } from '../page-builder/pagesApi';
import { can, notify } from '../session';

/*
 * The "Aparência" screen: the settings groups with screen "appearance" (header and footer, in
 * App\Settings\SiteSettings), saved with the same PATCH as Definições but only with their own values.
 * Every change redraws the live preview after a short pause, without saving.
 */

const TABS = [
    { value: 'header', label: 'Cabeçalho' },
    { value: 'footer', label: 'Rodapé' },
];

/** Names and descriptions of the layouts in App\Support\Appearance. A layout added there and not here shows its value. */
const LAYOUTS = {
    classico: { label: 'Clássico', description: 'Logótipo à esquerda, menu e botão à direita.', short: 'Menu e botão à direita' },
    centrado: { label: 'Centrado', description: 'Logótipo ao centro e o menu por baixo.', short: 'Logótipo ao centro' },
    flutuante: { label: 'Flutuante', description: 'Barra branca com cantos redondos, por cima da página.', short: 'Barra redonda por cima' },
    'ecra-inteiro': { label: 'Menu em ecrã inteiro', description: 'Só o logótipo e o botão Menu, que abre o menu em grande.', short: 'Abre o menu em grande' },
    simples: { label: 'Simples', description: 'Uma linha com o nome, o menu e os direitos.', short: 'Uma linha só' },
    colunas: { label: 'Colunas', description: 'Menu, contactos, horário e redes sociais em colunas.', short: 'Menu, contactos e horário' },
    grande: { label: 'Grande', description: 'Chamada para contacto e o nome em letra enorme.', short: 'Chamada e nome em grande' },
};

/** What App\Support\Appearance::from uses for a value never set, so the screen shows what the site shows. */
const DEFAULTS = {
    header_layout: 'classico',
    header_sticky: true,
    header_transparent: true,
    header_button: false,
    announcement: false,
    footer_layout: 'colunas',
    footer_dark: false,
    footer_show_menu: true,
    footer_show_contacts: true,
    footer_show_hours: true,
    footer_show_social: true,
    footer_show_back_to_top: true,
};

const BEHAVIOUR = [
    { handle: 'header_sticky', title: 'Fixo no topo', description: 'Continua à vista quando se desce a página.', short: 'À vista ao descer a página.' },
    {
        handle: 'header_transparent',
        title: 'Transparente sobre a primeira imagem',
        description: 'Nas páginas que abrem com um slideshow ou uma imagem grande. Ao descer, passa a branco.',
        short: 'Quando a página abre com um slideshow ou uma imagem grande.',
    },
];
const BUTTON_FIELDS = [
    { handle: 'header_button_label', label: 'Texto do botão' },
    { handle: 'header_button_url', label: 'Link' },
];
const ANNOUNCEMENT_LINK = [
    { handle: 'announcement_link_label', label: 'Texto do link' },
    { handle: 'announcement_url', label: 'Link' },
];
const FOOTER_SHOW = ['footer_show_menu', 'footer_show_contacts', 'footer_show_hours', 'footer_show_social', 'footer_show_back_to_top'];
const BACKGROUNDS = [
    { value: false, label: 'Claro' },
    { value: true, label: 'Escuro' },
];
const CTA_TEXT = [
    { handle: 'footer_cta_title', label: 'Título' },
    { handle: 'footer_cta_text', label: 'Texto' },
];
const CTA_BUTTON = [
    { handle: 'footer_cta_button_label', label: 'Texto do botão' },
    { handle: 'footer_cta_button_url', label: 'Link' },
];

/** A layout choice: a row with a radio on a phone, a card with a large drawing from 768 px. */
const CHOICE_CARD =
    'group relative flex cursor-pointer items-center gap-3 border-t border-line px-4 py-2 min-h-16 has-focus-visible:outline-2 has-focus-visible:-outline-offset-2 has-focus-visible:outline-accent md:min-h-0 md:flex-col md:items-stretch md:gap-2.5 md:rounded-[10px] md:border md:p-2.5 md:pb-3 md:transition-shadow md:hover:bg-subtle md:has-checked:border-accent md:has-checked:ring-[3px] md:has-checked:ring-accent/15 md:has-focus-visible:outline-offset-2';
const RADIO_DOT = 'flex size-[22px] shrink-0 items-center justify-center rounded-full border-[1.5px] border-control group-has-checked:border-2 group-has-checked:border-accent md:hidden';
const LINK = 'flex min-h-8 items-center self-start text-[13px] font-medium text-accent underline-offset-4 hover:underline pointer-coarse:min-h-11 max-md:text-[14px]';

const route = useRoute();
const router = useRouter();
const siteId = computed(() => route.params.siteId);
/** Only those who manage the site change its look (the server answers 403 to the others). */
const canManage = computed(() => can(siteId.value, 'manage'));

const settings = ref(null);
const values = ref({});
const savedJson = ref('');
const busy = ref(false);
const error = ref(null);
const loadError = ref(null);

/** The fields of the Aparência groups, by handle, as the server declares them. */
const fields = computed(() =>
    Object.fromEntries(
        (settings.value?.groups ?? [])
            .filter((group) => group.screen === 'appearance')
            .flatMap((group) => group.fields)
            .map((field) => [field.handle, field]),
    ),
);
/** Only these go to the server, when saving and for the preview. */
const appearanceValues = computed(() => Object.fromEntries(Object.keys(fields.value).map((handle) => [handle, values.value[handle] ?? null])));
const dirty = computed(() => !!settings.value && JSON.stringify(appearanceValues.value) !== savedJson.value);

function layoutOptions(handle) {
    return (fields.value[handle]?.options?.choices ?? []).map((value) => ({ value, ...(LAYOUTS[value] ?? { label: value, description: '', short: '' }) }));
}
const headerLayouts = computed(() => layoutOptions('header_layout'));
const footerLayouts = computed(() => layoutOptions('footer_layout'));

/** A field of the server with the shorter name this screen gives it inside its card. */
function labelled({ handle, label }) {
    return { ...(fields.value[handle] ?? { handle, type: 'text', options: {} }), label };
}

/** The values as the site uses them: what was never set takes the layout's default. */
function applyDefaults(stored) {
    const result = { ...stored };
    for (const [handle, value] of Object.entries(DEFAULTS)) {
        result[handle] ??= value;
    }
    return result;
}

/* Tabs: ?tab=footer opens the footer, so a link or a reload keeps the place. */
const tab = computed(() => (route.query.tab === 'footer' ? 'footer' : 'header'));

function setTab(value) {
    if (value !== tab.value) {
        router.replace({ query: value === 'footer' ? { tab: 'footer' } : {} });
    }
}

function onTabKeydown(event) {
    const index = TABS.findIndex((option) => option.value === tab.value);
    const next = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: TABS.length - 1 }[event.key];
    if (next === undefined) {
        return;
    }
    event.preventDefault();
    const option = TABS[(next + TABS.length) % TABS.length];
    setTab(option.value);
    nextTick(() => document.getElementById(`appearance-tab-${option.value}`)?.focus());
}

/* The live preview. Phones start with the phone width. */
const device = ref(window.matchMedia('(width < 48rem)').matches ? 'phone' : 'desktop');
const preview = reactive({ html: null, status: 'loading', message: '', error: null });
let previewTimer = null;
let previewVersion = 0;
let previewedJson = '';

async function refreshPreview() {
    clearTimeout(previewTimer);
    const version = ++previewVersion;
    previewedJson = JSON.stringify(appearanceValues.value);
    preview.status = preview.html === null ? 'loading' : 'updating';
    try {
        const html = await previewAppearance(siteId.value, appearanceValues.value);
        if (version === previewVersion) {
            Object.assign(preview, { html, status: 'ready', message: '', error: null });
            // The server accepts these values: no field is wrong any more.
            error.value = null;
        }
    } catch (e) {
        if (version !== previewVersion) {
            return;
        }
        // A 422 with field errors is a value to correct; a 422 with only a message is a site without a home page.
        const invalid = e.status === 422 && Object.keys(e.errors ?? {}).length > 0;
        const noHome = e.status === 422 && !invalid;
        Object.assign(preview, { status: invalid ? 'invalid' : noHome ? 'no-home' : 'error', message: invalid ? '' : errorMessage(e), error: invalid ? e : null });
    }
}

watch(
    () => JSON.stringify(appearanceValues.value),
    (json) => {
        if (!settings.value || json === previewedJson) {
            return;
        }
        clearTimeout(previewTimer);
        previewTimer = setTimeout(refreshPreview, 400);
    },
);

/** The error under a field: from the last save, or from the preview while typing. */
function fieldError(handle) {
    const key = `values.${handle}`;
    return error.value?.field(key) ?? preview.error?.field(key) ?? null;
}

async function load() {
    loadError.value = null;
    settings.value = null;
    try {
        const loaded = await getSettings(siteId.value);
        values.value = applyDefaults(loaded.values ?? {});
        settings.value = loaded;
        savedJson.value = JSON.stringify(appearanceValues.value);
    } catch (e) {
        loadError.value = errorMessage(e);
        return;
    }
    refreshPreview();
}

async function save() {
    busy.value = true;
    error.value = null;
    try {
        const saved = await saveSettings(siteId.value, appearanceValues.value);
        values.value = applyDefaults(saved.values ?? {});
        settings.value = saved;
        savedJson.value = JSON.stringify(appearanceValues.value);
        notify('Aparência gravada. O site já a mostra.');
    } catch (e) {
        error.value = e;
        if (e.status === 422) {
            // Opens the part where the first refused field is.
            const handle = Object.keys(e.errors ?? {})[0]?.replace(/^values\./, '');
            const footerGroup = settings.value.groups.find((group) => group.handle === 'footer');
            if (handle && footerGroup?.fields.some((field) => field.handle === handle)) {
                setTab('footer');
            } else if (handle) {
                setTab('header');
            }
        }
        notify(e.status === 422 ? 'Há campos por corrigir.' : errorMessage(e), 'error');
    } finally {
        busy.value = false;
    }
}

function discard() {
    values.value = { ...values.value, ...JSON.parse(savedJson.value) };
    error.value = null;
}

watch(siteId, (id) => id && canManage.value && load(), { immediate: true });

onBeforeRouteLeave(() => !dirty.value || window.confirm('Há alterações por gravar. Sair mesmo assim?'));

function warnOnClose(event) {
    if (dirty.value) {
        event.preventDefault();
        event.returnValue = '';
    }
}
onMounted(() => window.addEventListener('beforeunload', warnOnClose));
onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', warnOnClose);
    clearTimeout(previewTimer);
});
</script>
