<template>
    <GuestCard :title="done ? 'Palavra-passe mudada' : 'Nova palavra-passe'">
        <template v-if="!done && complete" #lead>
            Para a conta <strong class="font-medium break-all text-ink">{{ email }}</strong>.
        </template>

        <div v-if="!complete" class="flex flex-col gap-5">
            <p class="text-[14px] leading-relaxed">Esta ligação está incompleta. Copie-a inteira do email ou peça uma nova.</p>
            <RouterLink :to="{ name: 'password.forgot' }" class="btn btn-primary self-start">Pedir uma ligação nova</RouterLink>
        </div>

        <div v-else-if="done" class="flex flex-col gap-5" role="status">
            <p class="text-[14px] leading-relaxed">Já pode entrar no painel com a palavra-passe nova.</p>
            <RouterLink :to="{ name: 'login', query: { email } }" class="btn btn-primary self-start">Entrar</RouterLink>
        </div>

        <form v-else class="flex flex-col gap-5" @submit.prevent="submit">
            <!-- For password managers: the account this password belongs to. -->
            <input :value="email" type="email" autocomplete="username" class="sr-only" tabindex="-1" aria-hidden="true" readonly />
            <label class="label">
                Palavra-passe nova
                <input v-model="password" type="password" autocomplete="new-password" required autofocus class="input" />
                <span class="hint">Pelo menos 12 caracteres, com letras e números.</span>
            </label>
            <label class="label">
                Repita a palavra-passe nova
                <input v-model="confirmation" type="password" autocomplete="new-password" required class="input" />
            </label>
            <div v-if="error" class="flex flex-col gap-2" role="alert">
                <p class="text-sm text-danger">{{ error }}</p>
                <RouterLink v-if="linkExpired" :to="{ name: 'password.forgot', query: { email } }" class="self-start text-xs text-muted underline underline-offset-4 hover:text-ink">
                    Pedir uma ligação nova
                </RouterLink>
            </div>
            <button type="submit" class="btn btn-primary py-2.5" :disabled="busy">{{ busy ? 'A gravar…' : 'Gravar a palavra-passe' }}</button>
        </form>
    </GuestCard>
</template>

<script setup>
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, errorMessage } from '../api';
import GuestCard from '../components/GuestCard.vue';
import { passwordProblem } from '../text';

/** Opened from the link in the email: /admin/redefinir-palavra-passe?token=…&email=… */
const route = useRoute();
const router = useRouter();
const token = typeof route.query.token === 'string' ? route.query.token : '';
const email = typeof route.query.email === 'string' ? route.query.email : '';
// The token is kept only in this screen: it leaves the address bar and the browser history.
if (token !== '') {
    router.replace({ path: route.path });
}
const complete = computed(() => token !== '' && email !== '');

const password = ref('');
const confirmation = ref('');
const busy = ref(false);
const error = ref('');
const linkExpired = ref(false);
const done = ref(false);

async function submit() {
    error.value = passwordProblem(password.value, confirmation.value) ?? '';
    linkExpired.value = false;
    if (error.value) {
        return;
    }
    busy.value = true;
    try {
        await api('/reset-password', {
            method: 'POST',
            body: { token, email, password: password.value, password_confirmation: confirmation.value },
        });
        done.value = true;
    } catch (e) {
        if (e.status === 429) {
            error.value = errorMessage(e);
        } else if (e.field('password')) {
            error.value = e.field('password');
        } else {
            // A wrong or old token comes back on "email" or "token": the link has to be asked again.
            error.value = e.field('token') || e.field('email') || e.message;
            linkExpired.value = e.status === 422;
        }
    } finally {
        busy.value = false;
    }
}
</script>
