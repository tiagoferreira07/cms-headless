<template>
    <GuestCard :title="step === 'code' ? 'Verificação em dois passos' : 'Entrar no painel'">
        <form v-if="step === 'password'" class="flex flex-col gap-5" @submit.prevent="submit">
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

        <!-- Second step, when the account has two-step verification on. The email and the password stay in memory
             only until the sign-in ends: the server keeps nothing between the two steps. -->
        <form v-else class="flex flex-col gap-5" @submit.prevent="submit">
            <p class="text-sm text-muted">
                {{
                    useRecovery
                        ? 'Escreva um dos códigos de recuperação que guardou quando ligou a verificação em dois passos. Cada um serve uma vez.'
                        : 'Abra a aplicação de autenticação no telemóvel e escreva o código de 6 algarismos.'
                }}
            </p>
            <label v-if="!useRecovery" class="label">
                Código
                <input
                    ref="codeInput"
                    v-model="code"
                    class="input font-mono tracking-[0.2em]"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="7"
                    placeholder="000000"
                    required
                />
            </label>
            <label v-else class="label">
                Código de recuperação
                <input ref="codeInput" v-model="recoveryCode" class="input font-mono" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="50" required />
            </label>
            <p v-if="error" class="text-sm text-danger" role="alert">{{ error }}</p>
            <button type="submit" class="btn btn-primary py-2.5" :disabled="busy">{{ busy ? 'A entrar…' : 'Entrar' }}</button>
            <div class="flex flex-wrap items-baseline justify-between gap-3 text-xs">
                <button type="button" class="text-muted underline-offset-4 hover:text-ink hover:underline" @click="toggleRecovery">
                    {{ useRecovery ? 'Usar o código da aplicação' : 'Não tenho o telemóvel comigo' }}
                </button>
                <button type="button" class="text-muted underline-offset-4 hover:text-ink hover:underline" @click="back">Voltar</button>
            </div>
        </form>
    </GuestCard>
</template>

<script setup>
import { nextTick, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, errorMessage } from '../api';
import GuestCard from '../components/GuestCard.vue';
import { loadSites, session } from '../session';

const route = useRoute();
const router = useRouter();
const email = ref(typeof route.query.email === 'string' ? route.query.email : '');
const password = ref('');
/** password → code (only for an account with two-step verification on). */
const step = ref('password');
const useRecovery = ref(false);
const code = ref('');
const recoveryCode = ref('');
const codeInput = ref(null);
const error = ref('');
const busy = ref(false);

async function submit() {
    busy.value = true;
    error.value = '';
    const body = { email: email.value, password: password.value };
    if (step.value === 'code') {
        if (useRecovery.value) {
            body.recovery_code = recoveryCode.value;
        } else {
            body.code = code.value.replace(/\s+/g, '');
        }
    }
    try {
        const result = await api('/login', { method: 'POST', body });
        if (result.two_factor) {
            await showCodeStep();
            return;
        }
        password.value = '';
        session.user = result.user;
        await loadSites();
        const next = typeof route.query.next === 'string' && route.query.next.startsWith('/admin') ? route.query.next : '/admin';
        router.push(next);
    } catch (e) {
        if (e.status === 429) {
            error.value = errorMessage(e);
        } else if (step.value === 'code' && e.field('email')) {
            // The password stopped working between the two steps: start again.
            back();
            error.value = e.field('email');
        } else {
            error.value = e.field('code') || e.field('recovery_code') || e.field('email') || e.message;
        }
    } finally {
        busy.value = false;
    }
}

async function showCodeStep() {
    step.value = 'code';
    code.value = '';
    recoveryCode.value = '';
    await nextTick();
    codeInput.value?.focus();
}

async function toggleRecovery() {
    useRecovery.value = !useRecovery.value;
    error.value = '';
    await nextTick();
    codeInput.value?.focus();
}

function back() {
    step.value = 'password';
    useRecovery.value = false;
    password.value = '';
    error.value = '';
}
</script>
