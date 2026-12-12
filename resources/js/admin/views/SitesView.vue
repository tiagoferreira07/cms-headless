<template>
    <AppShell>
        <template #crumbs><span class="text-ink">Sites</span></template>

        <h1 class="text-2xl font-semibold tracking-tight">Sites</h1>
        <p class="-mt-2 text-muted">Cada site tem os seus conteúdos, ficheiros, membros e chaves de API.</p>

        <div class="grid grid-cols-[repeat(auto-fill,minmax(260px,1fr))] gap-3">
            <RouterLink
                v-for="site in session.sites"
                :key="site.id"
                :to="{ name: 'site', params: { siteId: site.id } }"
                class="card flex flex-col gap-1 p-4 hover:border-ink"
            >
                <span class="font-semibold">{{ site.name }}</span>
                <span class="handle">{{ site.slug }}</span>
            </RouterLink>
        </div>

        <form v-if="session.user?.is_super_admin" class="card flex flex-wrap items-end gap-3 p-4" @submit.prevent="create">
            <label class="label flex-[2_1_220px]">
                Nome do site
                <input v-model="form.name" class="input font-normal" required @input="autoSlug" />
                <ErrorText :message="error?.field('name')" />
            </label>
            <label class="label flex-[1_1_180px]">
                Slug
                <input v-model="form.slug" class="input font-mono font-normal" required pattern="[a-z0-9]+(-[a-z0-9]+)*" />
                <ErrorText :message="error?.field('slug')" />
            </label>
            <button class="btn btn-primary" :disabled="busy">Criar site</button>
        </form>
    </AppShell>
</template>

<script setup>
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api } from '../api';
import AppShell from '../components/AppShell.vue';
import ErrorText from '../components/ErrorText.vue';
import { loadSites, notify, session } from '../session';
import { slugify } from '../text';

const router = useRouter();
const form = reactive({ name: '', slug: '' });
const error = ref(null);
const busy = ref(false);

function autoSlug() {
    form.slug = slugify(form.name, '-');
}

async function create() {
    busy.value = true;
    error.value = null;
    try {
        const site = await api('/sites', { method: 'POST', body: form });
        await loadSites();
        notify('Site criado.');
        router.push({ name: 'collections', params: { siteId: site.id } });
    } catch (e) {
        error.value = e;
    } finally {
        busy.value = false;
    }
}
</script>
