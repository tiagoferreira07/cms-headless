<template>
    <AppShell>
        <template #crumbs><span class="text-ink">A minha conta</span></template>
        <template #actions>
            <span v-if="dirty" class="text-xs text-muted">Alterações por gravar</span>
            <button type="submit" form="account-form" class="btn btn-primary" :disabled="busy || !dirty">Gravar</button>
        </template>

        <div class="flex flex-col gap-1">
            <h1 class="text-[22px] font-semibold tracking-[-0.01em]">A minha conta</h1>
            <p class="text-[13px] text-muted">O nome que aparece no histórico, o email com que entra, a palavra-passe e a verificação em dois passos.</p>
        </div>

        <div class="flex max-w-2xl flex-col">
            <form id="account-form" class="flex flex-col" novalidate @submit.prevent="save">
                <section class="grid gap-x-8 gap-y-4 border-b border-line py-7 pt-2 md:grid-cols-[200px_1fr]">
                    <h2 class="text-[14px] font-semibold">Perfil</h2>
                    <div class="flex min-w-0 flex-col gap-4">
                        <label class="label">
                            Nome
                            <input v-model="form.name" class="input" autocomplete="name" required maxlength="255" />
                            <ErrorText :message="fieldError('name')" />
                        </label>
                        <label class="label">
                            Email
                            <input v-model="form.email" type="email" class="input" autocomplete="username" required maxlength="255" />
                            <ErrorText :message="fieldError('email')" />
                        </label>
                    </div>
                </section>

                <section class="grid gap-x-8 gap-y-4 border-b border-line py-7 md:grid-cols-[200px_1fr]">
                    <div class="flex flex-col gap-1">
                        <h2 class="text-[14px] font-semibold">Palavra-passe</h2>
                        <p class="text-[13px] text-muted">Deixe em branco para manter a atual.</p>
                    </div>
                    <div class="flex min-w-0 flex-col gap-4">
                        <label class="label">
                            Palavra-passe nova
                            <input v-model="form.password" type="password" class="input" autocomplete="new-password" />
                            <span class="hint">Pelo menos 12 caracteres, com letras e números. As sessões abertas noutros computadores terminam.</span>
                            <ErrorText :message="fieldError('password')" />
                        </label>
                        <label v-if="form.password" class="label">
                            Repita a palavra-passe nova
                            <input v-model="form.password_confirmation" type="password" class="input" autocomplete="new-password" />
                        </label>
                    </div>
                </section>

                <section v-if="needsCurrent" class="grid gap-x-8 gap-y-4 border-b border-line py-7 md:grid-cols-[200px_1fr]">
                    <div class="flex flex-col gap-1">
                        <h2 class="text-[14px] font-semibold">Confirmar</h2>
                        <p class="text-[13px] text-muted">Para mudar o email ou a palavra-passe, confirme que é você.</p>
                    </div>
                    <label class="label">
                        Palavra-passe atual
                        <input v-model="form.current_password" type="password" class="input" autocomplete="current-password" />
                        <ErrorText :message="fieldError('current_password')" />
                    </label>
                </section>
            </form>

            <TwoFactorSection />
        </div>
    </AppShell>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { api } from '../api';
import AppShell from '../components/AppShell.vue';
import ErrorText from '../components/ErrorText.vue';
import TwoFactorSection from '../components/TwoFactorSection.vue';
import { notify, session } from '../session';
import { passwordProblem } from '../text';

const form = reactive({ name: '', email: '', password: '', password_confirmation: '', current_password: '' });
const busy = ref(false);
const error = ref(null);
const localErrors = ref({});

function reset() {
    Object.assign(form, { name: session.user?.name ?? '', email: session.user?.email ?? '', password: '', password_confirmation: '', current_password: '' });
}
reset();

const nameChanged = computed(() => form.name.trim() !== session.user?.name);
const emailChanged = computed(() => form.email.trim() !== session.user?.email);
const needsCurrent = computed(() => emailChanged.value || form.password !== '');
const dirty = computed(() => nameChanged.value || emailChanged.value || form.password !== '');

// A message from the last check goes away as soon as the form changes.
watch(form, () => (localErrors.value = {}));

function fieldError(key) {
    return localErrors.value[key] ?? error.value?.field(key) ?? null;
}

/** Checks what the panel can check, so the common mistakes are explained before anything is sent. */
function check() {
    const problems = {};
    if (!form.name.trim()) {
        problems.name = 'Indique o seu nome.';
    }
    if (!/^[^\s@]+@[^\s@]+$/.test(form.email.trim())) {
        problems.email = 'Indique um email válido.';
    }
    if (form.password) {
        const problem = passwordProblem(form.password, form.password_confirmation);
        if (problem) {
            problems.password = problem;
        }
    }
    if (needsCurrent.value && !form.current_password) {
        problems.current_password = 'Indique a palavra-passe atual.';
    }
    localErrors.value = problems;
    return Object.keys(problems).length === 0;
}

async function save() {
    error.value = null;
    if (!dirty.value || !check()) {
        return;
    }
    const changingPassword = form.password !== '';
    const body = {};
    if (nameChanged.value) {
        body.name = form.name.trim();
    }
    if (emailChanged.value) {
        body.email = form.email.trim();
    }
    if (changingPassword) {
        body.password = form.password;
        body.password_confirmation = form.password_confirmation;
    }
    if (needsCurrent.value) {
        body.current_password = form.current_password;
    }

    busy.value = true;
    try {
        session.user = (await api('/me', { method: 'PATCH', body })).user;
        reset();
        notify(changingPassword ? 'Palavra-passe mudada. As outras sessões foram terminadas.' : 'Conta atualizada.');
    } catch (e) {
        error.value = e;
        notify(e.status === 422 ? 'Há campos por corrigir.' : e.message, 'error');
    } finally {
        busy.value = false;
    }
}
</script>
