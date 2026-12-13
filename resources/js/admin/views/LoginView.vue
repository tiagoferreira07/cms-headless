<template>
    <GuestCard title="Entrar no painel">
        <form class="flex flex-col gap-5" @submit.prevent="submit">
            <label class="label">
                Email
                <input v-model="email" type="email" autocomplete="username" required class="input" />
            </label>
            <div class="flex flex-col gap-1.5">
                <div class="flex items-baseline justify-between gap-3">
                    <label for="login-password" class="text-[13px] font-medium">Palavra-passe</label>
                    <RouterLink :to="{ name: 'password.forgot', query: email ? { email } : {} }" class="text-xs text-muted underline-offset-4 hover:text-ink hover:underline">
                        Esqueci-me da palavra-passe
                    </RouterLink>
                </div>
                <input id="login-password" v-model="password" type="password" autocomplete="current-password" required class="input" />
            </div>
            <p v-if="error" class="text-sm text-danger" role="alert">{{ error }}</p>
            <button type="submit" class="btn btn-primary py-2.5" :disabled="busy">{{ busy ? 'A entrar…' : 'Entrar' }}</button>
        </form>
    </GuestCard>
</template>

<script setup>
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api';
import GuestCard from '../components/GuestCard.vue';
import { loadSites, session } from '../session';

const route = useRoute();
const router = useRouter();
const email = ref(typeof route.query.email === 'string' ? route.query.email : '');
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
        error.value = e.status === 429 ? 'Demasiadas tentativas. Espere um minuto.' : e.field('email') || e.message;
    } finally {
        busy.value = false;
    }
}
</script>
