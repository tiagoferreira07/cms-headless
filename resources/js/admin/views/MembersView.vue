<template>
    <AppShell>
        <template #crumbs><span class="text-ink">Membros</span></template>

        <div class="flex max-w-220 flex-col gap-4">
            <div class="flex flex-col gap-1">
                <h1 class="text-2xl font-semibold tracking-tight">Membros</h1>
                <span class="text-muted">Quem trabalha neste site e o que pode fazer.</span>
            </div>

            <div class="card overflow-x-auto">
                <table class="table-cards w-full border-collapse text-sm md:min-w-[560px]">
                    <thead><tr><th class="th">Nome</th><th class="th">Email</th><th class="th">Papel</th><th class="th"><span class="sr-only">Ações</span></th></tr></thead>
                    <tbody>
                        <tr v-for="member in members" :key="member.id">
                            <td class="td font-medium">{{ member.name }}</td>
                            <td class="td text-muted">{{ member.email }}</td>
                            <td class="td">
                                <select :value="member.role" class="input w-auto py-1.5" :aria-label="`Papel de ${member.name}`" @change="changeRole(member, $event.target.value)">
                                    <option v-for="(label, value) in ROLES" :key="value" :value="value">{{ label }}</option>
                                </select>
                            </td>
                            <td class="td td-actions text-right"><button type="button" class="btn btn-danger px-2.5 py-1.5" @click="remove(member)">Remover</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <form class="card flex flex-wrap items-end gap-3 p-4" @submit.prevent="add">
                <label class="label flex-[2_1_240px]">Email do utilizador<input v-model="form.email" type="email" autocomplete="off" class="input font-normal" required /><ErrorText :message="error?.field('email')" /></label>
                <label class="label flex-[1_1_160px]">
                    Papel
                    <select v-model="form.role" class="input font-normal"><option v-for="(label, value) in ROLES" :key="value" :value="value">{{ label }}</option></select>
                </label>
                <button class="btn btn-primary">Adicionar</button>
            </form>
            <p class="text-[13px] leading-normal text-muted">
                <strong class="font-medium text-ink">Owner</strong> gere tudo: coleções, chaves e membros ·
                <strong class="font-medium text-ink">Editor</strong> cria e edita registos e media ·
                <strong class="font-medium text-ink">Viewer</strong> só vê. O utilizador tem de existir; um super admin cria-o em Utilizadores.
            </p>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api } from '../api';
import AppShell from '../components/AppShell.vue';
import ErrorText from '../components/ErrorText.vue';
import { notify } from '../session';

const ROLES = { owner: 'Owner', editor: 'Editor', viewer: 'Viewer' };

const route = useRoute();
const siteId = computed(() => route.params.siteId);
const members = ref([]);
const form = reactive({ email: '', role: 'editor' });
const error = ref(null);

async function load() {
    members.value = await api(`/sites/${siteId.value}/members`);
}

async function add() {
    error.value = null;
    try {
        await api(`/sites/${siteId.value}/members`, { method: 'POST', body: form });
        form.email = '';
        notify('Membro adicionado.');
        await load();
    } catch (e) {
        error.value = e;
    }
}

async function changeRole(member, role) {
    try {
        await api(`/sites/${siteId.value}/members/${member.id}`, { method: 'PATCH', body: { role } });
        notify('Papel alterado.');
    } catch (e) {
        notify(e.message, 'error');
    }
    await load();
}

async function remove(member) {
    if (!confirm(`Remover ${member.name} deste site?`)) {
        return;
    }
    try {
        await api(`/sites/${siteId.value}/members/${member.id}`, { method: 'DELETE' });
        await load();
    } catch (e) {
        notify(e.message, 'error');
    }
}

watch(siteId, () => load(), { immediate: true });
</script>
