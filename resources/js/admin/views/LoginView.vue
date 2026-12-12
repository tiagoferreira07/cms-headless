<template>
    <main class="flex min-h-screen items-center justify-center p-6">
        <form class="card flex w-full max-w-sm flex-col gap-5 p-7" @submit.prevent="submit">
            <div class="flex flex-col gap-1">
                <span class="font-mono text-xs text-muted">CMS</span>
                <h1 class="text-2xl font-semibold tracking-tight">Entrar no painel</h1>
            </div>
            <label class="label">
                Email
                <input v-model="email" type="email" autocomplete="username" required class="input" />
            </label>
            <label class="label">
                Palavra-passe
                <input v-model="password" type="password" autocomplete="current-password" required class="input" />
            </label>
            <p v-if="error" class="text-sm text-danger" role="alert">{{ error }}</p>
            <button type="submit" class="btn btn-primary py-2.5" :disabled="busy">{{ busy ? 'A entrar…' : 'Entrar' }}</button>
        </form>
    </main>
</template>

<script setup>
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api';
import { loadSites, session } from '../session';

const route = useRoute();
const router = useRouter();
const email = ref('');
const password = ref('');
const error = ref('');
const busy = ref(false);

async function submit() {
    busy.value = true;
    error.value = '';
    try {
        session.user = (await api('/login', { method: 'POST', body: { email: email.value, password: password.value } })).user;
        await loadSites();
        const next = typeof route.query.next === 'string' && route.query.next.startsWith('/admin') ? route.query.next : '/admin';
        router.push(next);
    } catch (e) {
        error.value = e.status === 429 ? 'Demasiadas tentativas. Espera um minuto.' : e.field('email') || e.message;
    } finally {
        busy.value = false;
    }
}
</script>
