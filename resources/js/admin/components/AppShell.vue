<template>
    <div class="flex min-h-screen flex-col lg:flex-row">
        <!-- Below 1024 px the sidebar is a drawer, opened from this bar. -->
        <div class="sticky top-0 z-30 flex h-14 shrink-0 items-center gap-1 border-b border-line bg-canvas px-2 lg:hidden" :inert="navOpen || undefined">
            <button
                ref="navButton"
                type="button"
                class="btn btn-ghost btn-icon size-11"
                :aria-expanded="navOpen ? 'true' : 'false'"
                aria-controls="app-nav"
                aria-label="Abrir o menu"
                @click="openNav"
            >
                <Icon name="menu" :size="20" />
            </button>
            <RouterLink :to="homeLink" class="flex min-h-11 min-w-0 items-center gap-2.5 rounded-ui pr-2 pl-1">
                <span class="flex size-7 shrink-0 items-center justify-center rounded-[5px] bg-ink text-[12px] font-semibold text-on-ink">{{ siteInitial }}</span>
                <span class="truncate text-[15px] font-semibold">{{ siteName }}</span>
            </RouterLink>
            <!-- A screen's main action, kept in sight while it scrolls (Aparência's Gravar). -->
            <div v-if="$slots.bar" class="ml-auto flex shrink-0 items-center gap-2 pr-1"><slot name="bar" /></div>
        </div>
        <div v-if="navOpen" class="fixed inset-0 z-40 bg-scrim lg:hidden" aria-hidden="true" @click="closeNav"></div>

        <aside
            id="app-nav"
            ref="nav"
            aria-label="Menu do painel"
            class="flex shrink-0 flex-col gap-6 px-3 pt-3 pb-3 lg:sticky lg:top-0 lg:h-screen lg:w-60 lg:overflow-y-auto max-lg:fixed max-lg:inset-y-0 max-lg:left-0 max-lg:z-50 max-lg:w-[min(320px,calc(100vw-48px))] max-lg:overflow-y-auto max-lg:overscroll-contain max-lg:bg-canvas max-lg:pb-[max(0.75rem,env(safe-area-inset-bottom))] max-lg:shadow-pop max-lg:transition-[translate,visibility] max-lg:duration-200 motion-reduce:transition-none"
            :class="navOpen ? 'max-lg:transition-[translate]' : 'max-lg:invisible max-lg:-translate-x-full'"
            :role="navOpen ? 'dialog' : undefined"
            :aria-modal="navOpen ? 'true' : undefined"
            @keydown="onNavKeydown"
        >
            <div class="flex items-center gap-1">
                <RouterLink :to="homeLink" class="flex min-w-0 flex-1 items-center gap-2.5 rounded-ui px-2 py-1.5 hover:bg-hover">
                    <span class="flex size-7 shrink-0 items-center justify-center rounded-[5px] bg-ink text-[12px] font-semibold text-on-ink">{{ siteInitial }}</span>
                    <span class="flex min-w-0 flex-col leading-tight">
                        <span class="truncate text-[13.5px] font-semibold">{{ siteName }}</span>
                        <span class="truncate text-xs text-muted">{{ siteDomain }}</span>
                    </span>
                </RouterLink>
                <button type="button" class="btn btn-ghost btn-icon size-11 text-muted lg:hidden" aria-label="Fechar o menu" @click="closeNav"><Icon name="x" :size="20" /></button>
            </div>

            <nav v-if="siteId" aria-label="Início" class="-mb-3 flex flex-col gap-px">
                <RouterLink :to="{ name: 'site', params: { siteId } }" :class="navClass(route.name === 'site')">
                    <Icon name="home" /><span class="flex-1 truncate">Início</span>
                </RouterLink>
            </nav>

            <nav v-if="siteId" aria-label="Conteúdo" class="flex flex-col gap-px">
                <span class="eyebrow px-2 pb-1.5">Conteúdo</span>
                <RouterLink :to="{ name: 'pages', params: { siteId } }" :class="navClass(route.name?.startsWith('page'))">
                    <Icon name="pages" /><span class="flex-1 truncate">Páginas</span>
                </RouterLink>
                <RouterLink
                    v-for="c in session.collections"
                    :key="c.id"
                    :to="{ name: 'entries', params: { siteId, collectionId: c.id } }"
                    :class="navClass(route.params.collectionId === c.id && route.name?.startsWith('entr'))"
                >
                    <Icon name="collection" /><span class="flex-1 truncate">{{ c.name }}</span>
                    <span class="font-mono text-[11px] text-faint">{{ c.kind === 'singleton' ? '' : c.entries_count }}</span>
                </RouterLink>
                <RouterLink :to="{ name: 'media', params: { siteId } }" :class="navClass(route.name === 'media')">
                    <Icon name="media" /><span class="flex-1 truncate">Ficheiros</span>
                </RouterLink>
                <RouterLink :to="{ name: 'messages', params: { siteId } }" :class="navClass(route.name === 'messages')">
                    <Icon name="inbox" /><span class="flex-1 truncate">Mensagens</span>
                    <span v-if="unreadCount" class="rounded-full bg-ink px-1.5 font-mono text-[11px] leading-[18px] font-medium text-on-ink">
                        {{ unreadCount }}<span class="sr-only"> por ler</span>
                    </span>
                </RouterLink>
                <!-- What editors and owners deleted; viewers cannot delete, so they do not see it. -->
                <RouterLink v-if="can(siteId, 'edit')" :to="{ name: 'trash', params: { siteId } }" :class="navClass(route.name === 'trash')">
                    <Icon name="trash" /><span class="flex-1 truncate">Caixote</span>
                </RouterLink>
            </nav>

            <!-- Menus are content (editors and owners); the site's look and settings stay with those who manage it. -->
            <nav v-if="siteId && can(siteId, 'edit')" aria-label="Site" class="flex flex-col gap-px">
                <span class="eyebrow px-2 pb-1.5">Site</span>
                <RouterLink :to="{ name: 'menus', params: { siteId } }" :class="navClass(route.name === 'menus')">
                    <Icon name="menu" /><span class="flex-1 truncate">Menus</span>
                </RouterLink>
                <RouterLink v-if="can(siteId, 'manage')" :to="{ name: 'appearance', params: { siteId } }" :class="navClass(route.name === 'appearance')">
                    <Icon name="appearance" /><span class="flex-1 truncate">Aparência</span>
                </RouterLink>
                <RouterLink v-if="can(siteId, 'manage')" :to="{ name: 'settings', params: { siteId } }" :class="navClass(route.name === 'settings')">
                    <Icon name="settings" /><span class="flex-1 truncate">Definições</span>
                </RouterLink>
            </nav>

            <nav v-if="siteId && can(siteId, 'manage')" aria-label="Programadores" class="flex flex-col gap-px">
                <span class="eyebrow px-2 pb-1.5">Programadores</span>
                <RouterLink :to="{ name: 'collections', params: { siteId } }" :class="navClass(route.name?.startsWith('collection'))">
                    <Icon name="builder" /><span class="flex-1 truncate">Coleções</span>
                </RouterLink>
                <RouterLink :to="{ name: 'api-keys', params: { siteId } }" :class="navClass(route.name === 'api-keys')">
                    <Icon name="key" /><span class="flex-1 truncate">Chaves de API</span>
                </RouterLink>
                <RouterLink :to="{ name: 'webhooks', params: { siteId } }" :class="navClass(route.name === 'webhooks')">
                    <Icon name="webhook" /><span class="flex-1 truncate">Webhooks</span>
                </RouterLink>
            </nav>

            <nav v-if="(siteId && can(siteId, 'manage')) || session.user?.is_super_admin" aria-label="Equipa" class="flex flex-col gap-px">
                <span class="eyebrow px-2 pb-1.5">Equipa</span>
                <RouterLink v-if="siteId && can(siteId, 'manage')" :to="{ name: 'members', params: { siteId } }" :class="navClass(route.name === 'members')">
                    <Icon name="member" /><span class="flex-1 truncate">Membros</span>
                </RouterLink>
                <RouterLink v-if="session.user?.is_super_admin" :to="{ name: 'users' }" :class="navClass(route.name === 'users')">
                    <Icon name="users" /><span class="flex-1 truncate">Utilizadores</span>
                </RouterLink>
            </nav>

            <ThemeSwitch class="mx-2 mt-auto" />
            <div class="-mt-3 flex items-center gap-1">
                <RouterLink
                    :to="{ name: 'account' }"
                    class="flex min-w-0 flex-1 items-center gap-2.5 rounded-ui px-2 py-1.5 transition-colors"
                    :class="route.name === 'account' ? 'bg-surface shadow-[0_0_0_1px_var(--color-line)]' : 'hover:bg-hover'"
                    title="A minha conta"
                >
                    <span class="sr-only">A minha conta:</span>
                    <span class="flex size-7 shrink-0 items-center justify-center rounded-full border border-control bg-surface text-[11px] font-semibold">{{ initials }}</span>
                    <span class="flex min-w-0 flex-1 flex-col leading-tight">
                        <span class="truncate text-[13px] font-medium">{{ session.user?.name }}</span>
                        <span class="text-xs text-muted">{{ roleLabel }}</span>
                    </span>
                </RouterLink>
                <button type="button" class="btn btn-ghost btn-icon text-muted" title="Sair" aria-label="Sair" @click="logout"><Icon name="logout" /></button>
            </div>
        </aside>

        <main class="flex min-w-0 flex-1 flex-col md:p-2 lg:pl-0" :inert="navOpen || undefined">
            <div class="flex min-h-full flex-1 flex-col border-line bg-surface md:rounded-sheet md:border">
                <header class="flex min-h-13 flex-wrap items-center justify-between gap-x-3 gap-y-2 border-b border-line px-4 py-2 md:px-6">
                    <div class="flex min-w-0 flex-wrap items-center gap-1.5 text-[13px] text-muted max-md:text-[14px] [&_a:hover]:text-ink pointer-coarse:[&_a]:inline-flex pointer-coarse:[&_a]:min-h-11 pointer-coarse:[&_a]:items-center">
                        <slot name="crumbs" />
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <slot name="actions" />
                    </div>
                </header>
                <div class="flex flex-col gap-5 px-4 py-5 text-[15px] md:px-6 md:py-6 md:text-base lg:px-8">
                    <slot />
                </div>
            </div>
        </main>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api';
import { can, loadCollections, loadUnreadCount, roleIn, session } from '../session';
import Icon from './ui/Icon.vue';
import ThemeSwitch from './ui/ThemeSwitch.vue';

const route = useRoute();
const router = useRouter();
const siteId = computed(() => route.params.siteId || session.sites[0]?.id || '');
const homeLink = computed(() => (siteId.value ? { name: 'site', params: { siteId: siteId.value } } : { name: 'home' }));
const site = computed(() => session.sites.find((s) => s.id === siteId.value));
const siteName = computed(() => site.value?.name ?? 'CMS');
const siteInitial = computed(() => siteName.value.trim().charAt(0).toUpperCase());
const siteDomain = computed(() => site.value?.domains?.[0] ?? 'Painel de conteúdos');

watch(
    siteId,
    (id) => {
        if (id) {
            loadCollections(id);
            loadUnreadCount(id);
        }
    },
    { immediate: true },
);

const unreadCount = computed(() => (session.unread.siteId === siteId.value ? session.unread.count : 0));

const initials = computed(() => (session.user?.name || '?').split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase());
const roleLabel = computed(() => {
    if (session.user?.is_super_admin) {
        return 'Super admin';
    }
    return { owner: 'Owner', editor: 'Editor', viewer: 'Viewer' }[roleIn(siteId.value)] ?? '';
});

function navClass(active) {
    return [
        'flex h-8 items-center gap-2.5 rounded-ui px-2 text-[13.5px] transition-colors pointer-coarse:h-11 pointer-coarse:text-[15px]',
        active ? 'bg-surface font-medium text-ink shadow-[0_0_0_1px_var(--color-line)]' : 'text-ink/85 hover:bg-hover [&_svg]:text-muted',
    ];
}

async function logout() {
    await api('/logout', { method: 'POST' }).catch(() => {});
    session.user = null;
    session.sites = [];
    session.collectionsSiteId = null;
    Object.assign(session.unread, { siteId: null, count: 0, loadedAt: 0 });
    router.push({ name: 'login' });
}

/*
 * The drawer (below 1024 px). While it is open the rest of the panel is inert, so focus stays
 * inside it; Tab and Shift+Tab go round its links. It closes with Esc, a tap on the backdrop,
 * the close button or by moving to another screen, and gives the focus back to the menu button.
 */
const nav = ref(null);
const navButton = ref(null);
const navOpen = ref(false);
const wide = window.matchMedia('(min-width: 64rem)');

function focusables() {
    return [...(nav.value?.querySelectorAll('a[href], button:not([disabled])') ?? [])].filter((el) => el.offsetParent !== null);
}

async function openNav() {
    navOpen.value = true;
    await nextTick();
    focusables()[0]?.focus();
}

function closeNav() {
    if (!navOpen.value) {
        return;
    }
    const hadFocus = nav.value?.contains(document.activeElement);
    navOpen.value = false;
    if (hadFocus && !wide.matches) {
        nextTick(() => navButton.value?.focus());
    }
}

function onNavKeydown(event) {
    if (!navOpen.value) {
        return;
    }
    if (event.key === 'Escape') {
        event.preventDefault();
        closeNav();
    } else if (event.key === 'Tab') {
        const items = focusables();
        const [first, last] = [items[0], items.at(-1)];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last?.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first?.focus();
        }
    }
}

watch(() => route.fullPath, closeNav);
// The page behind does not scroll while the drawer is open.
watch(navOpen, (open) => document.documentElement.classList.toggle('overflow-hidden', open));

const onWide = () => wide.matches && closeNav();
onMounted(() => wide.addEventListener('change', onWide));
onBeforeUnmount(() => {
    wide.removeEventListener('change', onWide);
    document.documentElement.classList.remove('overflow-hidden');
});
</script>
