<template>
    <div class="flex min-h-screen flex-wrap">
        <aside class="flex w-full flex-col gap-5 border-b border-line bg-white px-3 py-4 md:sticky md:top-0 md:h-screen md:w-62 md:shrink-0 md:overflow-y-auto md:border-r md:border-b-0">
            <label class="flex flex-col gap-1">
                <span class="sr-only">Site</span>
                <select
                    v-if="session.sites.length"
                    :value="siteId"
                    class="input cursor-pointer font-semibold"
                    @change="switchSite($event.target.value)"
                >
                    <option v-if="!siteId" value="" disabled>Escolhe um site</option>
                    <option v-for="site in session.sites" :key="site.id" :value="site.id">{{ site.name }}</option>
                </select>
            </label>

            <nav v-if="siteId" aria-label="Conteúdo" class="flex flex-col gap-0.5">
                <span class="px-2.5 pb-1.5 text-xs font-semibold text-muted">Conteúdo</span>
                <RouterLink
                    v-for="c in session.collections"
                    :key="c.id"
                    :to="{ name: 'entries', params: { siteId, collectionId: c.id } }"
                    :class="navClass(route.params.collectionId === c.id && route.name?.startsWith('entr'))"
                >
                    <span class="truncate">{{ c.name }}</span>
                    <span class="font-mono text-xs text-muted">{{ c.kind === 'singleton' ? '1' : c.entries_count }}</span>
                </RouterLink>
                <p v-if="!session.collections.length" class="px-2.5 text-sm text-muted">Ainda sem coleções.</p>
            </nav>

            <nav v-if="siteId" aria-label="Site" class="flex flex-col gap-0.5">
                <span class="px-2.5 pb-1.5 text-xs font-semibold text-muted">Site</span>
                <RouterLink :to="{ name: 'media', params: { siteId } }" :class="navClass(route.name === 'media')">Media</RouterLink>
                <template v-if="can(siteId, 'manage')">
                    <RouterLink :to="{ name: 'collections', params: { siteId } }" :class="navClass(route.name?.startsWith('collection'))">Coleções</RouterLink>
                    <RouterLink :to="{ name: 'api-keys', params: { siteId } }" :class="navClass(route.name === 'api-keys')">Chaves de API</RouterLink>
                    <RouterLink :to="{ name: 'webhooks', params: { siteId } }" :class="navClass(route.name === 'webhooks')">Webhooks</RouterLink>
                    <RouterLink :to="{ name: 'members', params: { siteId } }" :class="navClass(route.name === 'members')">Membros</RouterLink>
                </template>
            </nav>

            <nav v-if="session.user?.is_super_admin" aria-label="Administração" class="flex flex-col gap-0.5">
                <span class="px-2.5 pb-1.5 text-xs font-semibold text-muted">Administração</span>
                <RouterLink :to="{ name: 'sites' }" :class="navClass(route.name === 'sites')">Sites</RouterLink>
                <RouterLink :to="{ name: 'users' }" :class="navClass(route.name === 'users')">Utilizadores</RouterLink>
            </nav>

            <div class="mt-auto flex items-center gap-2.5 border-t border-line px-2 pt-3">
                <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-ink text-xs font-semibold text-white">{{ initials }}</span>
                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="truncate text-sm font-medium">{{ session.user?.name }}</span>
                    <span class="text-xs text-muted">{{ roleLabel }}</span>
                </span>
                <button type="button" class="text-xs text-muted underline-offset-2 hover:text-ink hover:underline" @click="logout">Sair</button>
            </div>
        </aside>

        <main class="flex min-w-0 flex-[999_1_640px] flex-col">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-line bg-white px-7 py-3.5">
                <div class="flex flex-wrap items-center gap-1.5 text-[13px] text-muted">
                    <slot name="crumbs" />
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <slot name="actions" />
                </div>
            </header>
            <div class="flex flex-col gap-4 px-7 py-6">
                <slot />
            </div>
        </main>
    </div>
</template>

<script setup>
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api';
import { can, loadCollections, roleIn, session } from '../session';

const route = useRoute();
const router = useRouter();
const siteId = computed(() => route.params.siteId || '');

watch(siteId, (id) => id && loadCollections(id), { immediate: true });

const initials = computed(() => (session.user?.name || '?').split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase());
const roleLabel = computed(() => {
    if (session.user?.is_super_admin) {
        return 'Super admin';
    }
    return { owner: 'Owner', editor: 'Editor', viewer: 'Viewer' }[roleIn(siteId.value)] ?? '';
});

function navClass(active) {
    return [
        'flex items-center justify-between gap-2 rounded-ui px-2.5 py-2 text-sm hover:bg-hover',
        active ? 'bg-hover font-semibold' : '',
    ];
}

function switchSite(id) {
    router.push({ name: 'site', params: { siteId: id } });
}

async function logout() {
    await api('/logout', { method: 'POST' }).catch(() => {});
    session.user = null;
    session.sites = [];
    session.collectionsSiteId = null;
    router.push({ name: 'login' });
}
</script>
