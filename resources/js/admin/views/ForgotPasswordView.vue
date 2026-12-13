<template>
    <GuestCard title="Recuperar a palavra-passe">
        <template v-if="!sent" #lead>Indique o email da sua conta. Enviamos-lhe uma ligação para escolher uma palavra-passe nova.</template>

        <div v-if="sent" class="flex flex-col gap-5" role="status">
            <p class="text-[14px] leading-relaxed">
                Se existir uma conta com <strong class="font-medium break-all">{{ email }}</strong>, vai receber em breve um email com a ligação.
            </p>
            <p class="text-[13px] text-muted">Não chegou? Veja a pasta de spam ou confirme o endereço e peça outra vez.</p>
            <div class="flex flex-wrap gap-2">
                <RouterLink :to="{ name: 'login', query: { email } }" class="btn btn-primary">Voltar à entrada</RouterLink>
                <button type="button" class="btn" @click="sent = false">Pedir outra vez</button>
            </div>
        </div>

        <form v-else class="flex flex-col gap-5" @submit.prevent="submit">
            <label class="label">
                Email
                <input v-model="email" type="email" autocomplete="username" required autofocus class="input" />
            </label>
            <p v-if="error" class="text-sm text-danger" role="alert">{{ error }}</p>
            <button type="submit" class="btn btn-primary py-2.5" :disabled="busy">{{ busy ? 'A enviar…' : 'Enviar ligação' }}</button>
            <RouterLink :to="{ name: 'login', query: email ? { email } : {} }" class="self-center text-xs text-muted underline-offset-4 hover:text-ink hover:underline">
                Voltar à entrada
            </RouterLink>
        </form>
    </GuestCard>
</template>

<script setup>
import { ref } from 'vue';
import { useRoute } from 'vue-router';
import { api } from '../api';
import GuestCard from '../components/GuestCard.vue';

const route = useRoute();
const email = ref(typeof route.query.email === 'string' ? route.query.email : '');
const sent = ref(false);
const busy = ref(false);
const error = ref('');

/** The answer is the same whether the account exists or not, so the screen never tells. */
async function submit() {
    busy.value = true;
    error.value = '';
    try {
        await api('/forgot-password', { method: 'POST', body: { email: email.value } });
        sent.value = true;
    } catch (e) {
        error.value = e.status === 429 ? 'Demasiados pedidos. Espere um minuto.' : e.field('email') || e.message;
    } finally {
        busy.value = false;
    }
}
</script>
