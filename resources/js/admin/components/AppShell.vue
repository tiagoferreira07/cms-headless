<template>
    <div class="flex min-h-screen flex-col md:flex-row">
        <aside class="flex w-full shrink-0 flex-col gap-6 px-3 pt-3 pb-3 md:sticky md:top-0 md:h-screen md:w-60 md:overflow-y-auto">
            <RouterLink :to="siteId ? { name: 'site', params: { siteId } } : { name: 'home' }" class="flex items-center gap-2.5 rounded-ui px-2 py-1.5 hover:bg-hover">
                <span class="flex size-7 shrink-0 items-center justify-center rounded-[5px] bg-ink text-[12px] font-semibold text-on-ink">{{ siteInitial }}</span>
                <span class="flex min-w-0 flex-col leading-tight">
                    <span class="truncate text-[13.5px] font-semibold">{{ siteName }}</span>
                    <span class="truncate text-xs text-muted">{{ siteDomain }}</span>
                </span>
            </RouterLink>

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
            </nav>

            <!-- Menus are content (editors and owners); the site's settings stay with those who manage it. -->
            <nav v-if="siteId && can(siteId, 'edit')" aria-label="Site" class="flex flex-col gap-px">
                <span class="eyebrow px-2 pb-1.5">Site</span>
                <RouterLink :to="{ name: 'menus', params: { siteId } }" :class="navClass(route.name === 'menus')">
                    <Icon name="menu" /><span class="flex-1 truncate">Menus</span>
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

        <main class="flex min-w-0 flex-1 flex-col md:py-2 md:pr-2">
            <div class="flex min-h-full flex-1 flex-col border-line bg-surface max-md:border-t md:rounded-sheet md:border">
                <header class="flex min-h-13 flex-wrap items-center justify-between gap-3 border-b border-line px-6 py-2">
                    <div class="flex min-w-0 flex-wrap items-center gap-1.5 text-[13px] text-muted [&_a:hover]:text-ink">
                        <slot name="crumbs" />
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <slot name="actions" />
                    </div>
                </header>
                <div class="flex flex-col gap-5 px-6 py-6 lg:px-8">
                    <slot />
                </div>
            </div>
        </main>
    </div>
</template>

<script setup>
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api';
import { can, loadCollections, loadUnreadCount, roleIn, session } from '../session';
import Icon from './ui/Icon.vue';
import ThemeSwitch from './ui/ThemeSwitch.vue';

const route = useRoute();
const router = useRouter();
const siteId = computed(() => route.params.siteId || session.sites[0]?.id || '');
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
        'flex h-8 items-center gap-2.5 rounded-ui px-2 text-[13.5px] transition-colors',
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
</script>
