<template>
    <section aria-labelledby="two-factor-title" class="grid gap-x-8 gap-y-4 py-7 md:grid-cols-[200px_1fr]">
        <div class="flex flex-col gap-1">
            <h2 id="two-factor-title" class="text-[14px] font-semibold">Verificação em dois passos</h2>
            <p class="text-[13px] text-muted">Além da palavra-passe, a entrada pede um código da aplicação de autenticação do telemóvel.</p>
        </div>

        <div class="flex min-w-0 flex-col gap-4">
            <!-- 1. On or off, with the buttons for what can be done next. -->
            <template v-if="step === 'idle'">
                <p class="flex items-center gap-2 text-sm">
                    <span class="size-[7px] rounded-full" :class="isOn ? 'bg-ok' : 'bg-faint'" aria-hidden="true"></span>
                    <span v-if="isOn">Ligada. {{ codesLeftText }}</span>
                    <span v-else>Desligada.</span>
                </p>
                <p v-if="!isOn" class="text-[13px] text-muted">
                    Funciona com o Google Authenticator, o Microsoft Authenticator, o 1Password ou outra aplicação que mostre códigos de 6 algarismos.
                </p>
                <div class="flex flex-wrap gap-2">
                    <button v-if="!isOn" type="button" class="btn btn-primary" @click="askPassword('enable')">Ligar</button>
                    <template v-else>
                        <button type="button" class="btn" @click="askPassword('codes')">Códigos de recuperação novos</button>
                        <button type="button" class="btn btn-danger" @click="askPassword('disable')">Desligar</button>
                    </template>
                </div>
            </template>

            <!-- 2. The current password before any change. -->
            <form v-else-if="step === 'password'" class="flex flex-col gap-4" novalidate @submit.prevent="sendPassword">
                <label class="label">
                    Palavra-passe atual
                    <input ref="passwordInput" v-model="password" type="password" class="input" autocomplete="current-password" />
                    <span class="hint">{{ PASSWORD_HINTS[action] }}</span>
                    <ErrorText :message="fieldError('current_password') || fieldError('two_factor')" />
                </label>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="btn" :class="action === 'disable' ? 'btn-danger' : 'btn-primary'" :disabled="busy">
                        {{ PASSWORD_BUTTONS[action] }}
                    </button>
                    <button type="button" class="btn btn-ghost" :disabled="busy" @click="cancel">Cancelar</button>
                </div>
            </form>

            <!-- 3. The QR code (or the key) for the app, then the code it shows. -->
            <form v-else-if="step === 'scan'" class="flex flex-col gap-4" novalidate @submit.prevent="confirm">
                <ol class="flex list-decimal flex-col gap-1 pl-5 text-sm">
                    <li>Abra a aplicação de autenticação no telemóvel e acrescente uma conta.</li>
                    <li>Leia este código com a câmara.</li>
                    <li>Escreva o código de 6 algarismos que a aplicação mostra.</li>
                </ol>
                <!-- The server's SVG: black on white, also in dark mode, so the camera reads it. -->
                <div class="w-fit rounded-ui border border-line bg-white p-2 [&>svg]:block [&>svg]:size-48" role="img" aria-label="Código QR para a aplicação de autenticação" v-html="setup.qr_svg"></div>
                <div class="flex flex-col gap-1">
                    <span class="hint">Não consegue ler o código? Escreva esta chave na aplicação:</span>
                    <code class="font-mono text-[13px] break-all select-all">{{ groupedSecret }}</code>
                </div>
                <label class="label max-w-56">
                    Código da aplicação
                    <input
                        ref="codeInput"
                        v-model="code"
                        class="input font-mono tracking-[0.2em]"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="7"
                        placeholder="000000"
                    />
                    <ErrorText :message="fieldError('code')" />
                </label>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary" :disabled="busy">Confirmar e ligar</button>
                    <button type="button" class="btn btn-ghost" :disabled="busy" @click="cancel">Cancelar</button>
                </div>
            </form>

            <!-- 4. The recovery codes, shown only this once. -->
            <div v-else-if="step === 'codes'" class="flex flex-col gap-4">
                <p class="text-sm">
                    Guarde estes códigos num sítio seguro (um gestor de palavras-passe, por exemplo). Cada um serve uma vez, para entrar sem o
                    telemóvel. Não voltam a ser mostrados.
                </p>
                <ul class="grid grid-cols-2 gap-x-6 gap-y-1 rounded-ui border border-line bg-subtle p-3 font-mono text-[13px] sm:w-fit" aria-label="Códigos de recuperação">
                    <li v-for="item in recoveryCodes" :key="item">{{ item }}</li>
                </ul>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn" @click="copyCodes"><Icon name="copy" :size="14" />Copiar</button>
                    <button type="button" class="btn btn-primary" @click="finish">Já guardei</button>
                </div>
            </div>
        </div>
    </section>
</template>

<script setup>
import { computed, nextTick, ref } from 'vue';
import { api } from '../api';
import { notify, session } from '../session';
import ErrorText from './ErrorText.vue';
import Icon from './ui/Icon.vue';

const PASSWORD_HINTS = {
    enable: 'Confirme que é você para ligar a verificação em dois passos.',
    codes: 'Os códigos de recuperação que tem agora deixam de servir.',
    disable: 'Depois disto, basta a palavra-passe para entrar.',
};
const PASSWORD_BUTTONS = { enable: 'Continuar', codes: 'Gerar códigos novos', disable: 'Desligar' };

/** idle → password → (enable) scan → codes, or (codes) codes, or (disable) idle. */
const step = ref('idle');
const action = ref('enable');
const password = ref('');
const code = ref('');
const setup = ref(null);
const recoveryCodes = ref([]);
const busy = ref(false);
const error = ref(null);
const localErrors = ref({});
const passwordInput = ref(null);
const codeInput = ref(null);

const isOn = computed(() => Boolean(session.user?.two_factor));
const codesLeftText = computed(() => {
    const left = session.user?.recovery_codes_left ?? 0;
    if (left === 0) {
        return 'Já não tem códigos de recuperação: gere códigos novos.';
    }
    return left === 1 ? 'Resta 1 código de recuperação.' : `Restam ${left} códigos de recuperação.`;
});
const groupedSecret = computed(() => (setup.value?.secret ?? '').replace(/(.{4})/g, '$1 ').trim());

function fieldError(key) {
    return localErrors.value[key] ?? error.value?.field(key) ?? null;
}

function clearErrors() {
    error.value = null;
    localErrors.value = {};
}

async function askPassword(next) {
    clearErrors();
    action.value = next;
    password.value = '';
    step.value = 'password';
    await nextTick();
    passwordInput.value?.focus();
}

function cancel() {
    clearErrors();
    password.value = '';
    code.value = '';
    setup.value = null;
    step.value = 'idle';
}

async function sendPassword() {
    clearErrors();
    if (!password.value) {
        localErrors.value = { current_password: 'Indique a palavra-passe atual.' };
        return;
    }
    busy.value = true;
    try {
        const body = { current_password: password.value };
        if (action.value === 'enable') {
            setup.value = await api('/me/two-factor', { method: 'POST', body });
            code.value = '';
            step.value = 'scan';
            await nextTick();
            codeInput.value?.focus();
        } else if (action.value === 'codes') {
            const result = await api('/me/two-factor/recovery-codes', { method: 'POST', body });
            session.user = result.user;
            recoveryCodes.value = result.recovery_codes;
            step.value = 'codes';
        } else {
            session.user = (await api('/me/two-factor', { method: 'DELETE', body })).user;
            step.value = 'idle';
            notify('Verificação em dois passos desligada.');
        }
        password.value = '';
    } catch (e) {
        error.value = e;
    } finally {
        busy.value = false;
    }
}

async function confirm() {
    clearErrors();
    const typed = code.value.replace(/\s+/g, '');
    if (!/^\d{6}$/.test(typed)) {
        localErrors.value = { code: 'Escreva os 6 algarismos que a aplicação mostra.' };
        return;
    }
    busy.value = true;
    try {
        const result = await api('/me/two-factor/confirm', { method: 'POST', body: { code: typed } });
        session.user = result.user;
        recoveryCodes.value = result.recovery_codes;
        setup.value = null;
        step.value = 'codes';
        notify('Verificação em dois passos ligada.');
    } catch (e) {
        error.value = e;
    } finally {
        busy.value = false;
    }
}

async function copyCodes() {
    try {
        await navigator.clipboard.writeText(recoveryCodes.value.join('\n'));
        notify('Códigos copiados.');
    } catch {
        notify('Não foi possível copiar. Selecione os códigos e copie-os à mão.', 'error');
    }
}

function finish() {
    recoveryCodes.value = [];
    step.value = 'idle';
}
</script>
