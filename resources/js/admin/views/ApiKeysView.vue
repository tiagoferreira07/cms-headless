<template>
    <AppShell>
        <template #crumbs><span class="text-ink">Chaves de API</span></template>

        <div class="flex max-w-260 flex-col gap-4">
            <div class="flex flex-col gap-1">
                <h1 class="text-2xl font-semibold tracking-tight">Chaves de API</h1>
                <span class="text-muted">Cada frontend lê o conteúdo deste site com uma chave. Uma chave só dá acesso a este site.</span>
            </div>

            <section v-if="created" class="flex flex-col gap-2.5 rounded-ui border border-accent bg-accent-soft px-4.5 py-4" role="alert">
                <strong class="font-semibold">Chave «{{ created.api_key.name }}» criada: copie-a agora. Não voltará a ser mostrada.</strong>
                <div class="flex flex-wrap items-center gap-2">
                    <code class="min-w-0 flex-[1_1_420px] overflow-x-auto rounded-ui border border-control bg-surface px-3 py-2.5 font-mono text-[13px] whitespace-nowrap">{{ created.key }}</code>
                    <button type="button" class="btn btn-primary" @click="copy">{{ copied ? 'Copiada' : 'Copiar' }}</button>
                </div>
                <span class="text-[13px] text-muted">Use-a no cabeçalho <span class="font-mono text-ink">Authorization: Bearer …</span> do seu frontend.</span>
            </section>

            <div class="card overflow-x-auto">
                <table class="table-cards w-full border-collapse text-sm md:min-w-[820px]">
                    <thead>
                        <tr>
                            <th class="th">Nome</th><th class="th">Chave</th><th class="th">Permissões</th><th class="th">Último uso</th><th class="th">Expira</th><th class="th">Estado</th>
                            <th class="th"><span class="sr-only">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="key in keys" :key="key.id">
                            <td class="td font-medium">{{ key.name }}</td>
                            <td class="td font-mono text-[13px]">{{ key.prefix }}_••••</td>
                            <td class="td text-[13px]">{{ abilityLabels(key) }}</td>
                            <td class="td text-muted"><span class="card-label">Último uso: </span>{{ key.last_used_at ? formatDate(key.last_used_at) : 'Nunca' }}</td>
                            <td class="td text-muted"><span class="card-label">Expira: </span>{{ key.expires_at ? formatDate(key.expires_at) : 'Nunca' }}</td>
                            <td class="td">
                                <span v-if="active(key)" class="inline-flex items-center gap-1.5 text-[13px]"><span class="size-[7px] rounded-full bg-ok"></span>Ativa</span>
                                <span v-else class="text-[13px] text-muted">{{ key.revoked_at ? 'Revogada' : 'Expirada' }}</span>
                            </td>
                            <td class="td td-actions text-right">
                                <button v-if="active(key)" type="button" class="btn btn-danger px-2.5 py-1.5" @click="revoke(key)">Revogar</button>
                            </td>
                        </tr>
                        <tr v-if="!keys.length"><td colspan="7" class="td py-10 text-center text-muted">Ainda não há chaves.</td></tr>
                    </tbody>
                </table>
            </div>

            <form class="card flex flex-wrap items-end gap-4 p-4" @submit.prevent="create">
                <label class="label flex-[2_1_220px]">Nome<input v-model="form.name" class="input font-normal" placeholder="Site público" required /><ErrorText :message="error?.field('name')" /></label>
                <fieldset class="flex flex-col gap-1.5">
                    <legend class="pb-1.5 text-sm font-medium">Permissões</legend>
                    <span class="flex gap-4 pb-2.5">
                        <!-- Every key reads: the server refuses one without "read". -->
                        <label class="flex items-center gap-1.5 text-sm" title="Todas as chaves leem o conteúdo publicado"><input type="checkbox" :checked="true" disabled /> Ler</label>
                        <label class="flex items-center gap-1.5 text-sm"><input v-model="form.preview" type="checkbox" /> Pré-visualizar</label>
                    </span>
                    <ErrorText :message="error?.field('abilities') || error?.field('abilities.0') || error?.field('abilities.1')" />
                </fieldset>
                <label class="label flex-[1_1_170px]">Expira em (opcional)<input v-model="form.expires_at" type="date" class="input font-mono font-normal" /><ErrorText :message="error?.field('expires_at')" /></label>
                <button class="btn btn-primary" :disabled="busy">Criar chave</button>
            </form>

            <div class="flex flex-wrap gap-4">
                <div class="card flex flex-[1_1_300px] flex-col gap-1.5 p-4">
                    <span class="flex items-center gap-2 text-[13px] font-medium">Ler <span class="tag">read</span></span>
                    <span class="text-[13px] leading-normal text-muted">Só conteúdo publicado. Para o site público.</span>
                </div>
                <div class="card flex flex-[1_1_300px] flex-col gap-1.5 p-4">
                    <span class="flex items-center gap-2 text-[13px] font-medium">Pré-visualizar <span class="tag">preview</span></span>
                    <span class="text-[13px] leading-normal text-muted">Também rascunhos, com <span class="font-mono">?preview=1</span>. Use-a só no servidor, nunca no browser.</span>
                </div>
            </div>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api } from '../api';
import AppShell from '../components/AppShell.vue';
import ErrorText from '../components/ErrorText.vue';
import { formatDate, notify } from '../session';

const route = useRoute();
const siteId = computed(() => route.params.siteId);
const keys = ref([]);
const created = ref(null);
const copied = ref(false);
const form = reactive({ name: '', preview: false, expires_at: '' });
const error = ref(null);
const busy = ref(false);

const ABILITIES = { read: 'Ler', preview: 'Pré-visualizar' };

const abilityLabels = (key) => key.abilities.map((ability) => ABILITIES[ability] ?? ability).join(' · ');
const active = (key) => !key.revoked_at && (!key.expires_at || new Date(key.expires_at) > new Date());

async function load() {
    keys.value = await api(`/sites/${siteId.value}/api-keys`);
}

async function create() {
    busy.value = true;
    error.value = null;
    try {
        created.value = await api(`/sites/${siteId.value}/api-keys`, {
            method: 'POST',
            body: { name: form.name, abilities: form.preview ? ['read', 'preview'] : ['read'], expires_at: form.expires_at || null },
        });
        copied.value = false;
        Object.assign(form, { name: '', preview: false, expires_at: '' });
        await load();
    } catch (e) {
        error.value = e;
    } finally {
        busy.value = false;
    }
}

async function copy() {
    await navigator.clipboard.writeText(created.value.key);
    copied.value = true;
}

async function revoke(key) {
    if (!confirm(`Revogar «${key.name}»? Os sites que a usam deixam de conseguir ler o conteúdo.`)) {
        return;
    }
    await api(`/sites/${siteId.value}/api-keys/${key.id}`, { method: 'DELETE' });
    notify('Chave revogada.');
    await load();
}

watch(siteId, () => {
    created.value = null;
    load();
}, { immediate: true });
</script>
