<template>
    <AppShell>
        <template #crumbs><span class="text-ink">Utilizadores</span></template>

        <h1 class="text-2xl font-semibold tracking-tight">Utilizadores</h1>

        <div class="card overflow-x-auto">
            <table class="table-cards w-full border-collapse text-sm md:min-w-[640px]">
                <thead>
                    <tr>
                        <th class="th">Nome</th>
                        <th class="th">Email</th>
                        <th class="th">Papel</th>
                        <th class="th">Dois passos</th>
                        <th class="th"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="user in users" :key="user.id">
                        <td class="td font-medium">{{ user.name }}</td>
                        <td class="td text-muted">{{ user.email }}</td>
                        <td class="td">{{ user.is_super_admin ? 'Super admin' : 'Membro' }}</td>
                        <td class="td" :class="user.two_factor ? '' : 'text-muted'"><span class="card-label">Dois passos: </span>{{ user.two_factor ? 'Ligada' : 'Desligada' }}</td>
                        <td class="td td-actions text-right">
                            <div v-if="user.id !== session.user.id" class="inline-flex flex-wrap justify-end gap-2">
                                <button v-if="user.two_factor" type="button" class="btn" @click="disableTwoFactor(user)">Desligar dois passos</button>
                                <button type="button" class="btn btn-danger" @click="remove(user)">Apagar</button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <form class="card flex flex-wrap items-end gap-3 p-4" @submit.prevent="create">
            <label class="label flex-[1_1_180px]">Nome<input v-model="form.name" autocomplete="off" class="input font-normal" required /><ErrorText :message="error?.field('name')" /></label>
            <label class="label flex-[1_1_220px]">Email<input v-model="form.email" type="email" autocomplete="off" class="input font-normal" required /><ErrorText :message="error?.field('email')" /></label>
            <label class="label flex-[1_1_200px]">Palavra-passe<input v-model="form.password" type="password" autocomplete="new-password" class="input font-normal" required minlength="12" /><ErrorText :message="error?.field('password')" /></label>
            <label class="flex items-center gap-2 pb-3 text-sm"><input v-model="form.is_super_admin" type="checkbox" /> Super admin</label>
            <button class="btn btn-primary" :disabled="busy">Criar utilizador</button>
        </form>
        <p class="text-[13px] text-muted">Depois de criar o utilizador, dá-lhe acesso ao site em <em>Membros</em>.</p>
    </AppShell>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { api } from '../api';
import AppShell from '../components/AppShell.vue';
import ErrorText from '../components/ErrorText.vue';
import { notify, session } from '../session';

const users = ref([]);
const form = reactive({ name: '', email: '', password: '', is_super_admin: false });
const error = ref(null);
const busy = ref(false);

async function load() {
    users.value = (await api('/users')).data;
}

async function create() {
    busy.value = true;
    error.value = null;
    try {
        await api('/users', { method: 'POST', body: form });
        Object.assign(form, { name: '', email: '', password: '', is_super_admin: false });
        notify('Utilizador criado.');
        await load();
    } catch (e) {
        error.value = e;
    } finally {
        busy.value = false;
    }
}

async function remove(user) {
    if (!confirm(`Apagar ${user.name}? Perde o acesso a todos os sites.`)) {
        return;
    }
    await api(`/users/${user.id}`, { method: 'DELETE' });
    notify('Utilizador apagado.');
    await load();
}

/** For someone who lost the phone and the recovery codes: they sign in with the password alone and turn it on again. */
async function disableTwoFactor(user) {
    if (!confirm(`Desligar a verificação em dois passos de ${user.name}? Passa a entrar só com a palavra-passe, até a voltar a ligar em A minha conta.`)) {
        return;
    }
    try {
        await api(`/users/${user.id}/two-factor`, { method: 'DELETE' });
        notify('Verificação em dois passos desligada.');
        await load();
    } catch (e) {
        notify(e.message, 'error');
    }
}

onMounted(load);
</script>
