<template>
    <AppShell>
        <template #crumbs><span class="text-ink">Webhooks</span></template>

        <div class="flex max-w-260 flex-col gap-4">
            <div class="flex flex-col gap-1">
                <h1 class="text-2xl font-semibold tracking-tight">Webhooks</h1>
                <span class="text-muted">Avisa outros serviços quando o conteúdo muda, por exemplo para reconstruir um site estático na Vercel ou Netlify.</span>
            </div>

            <p v-if="queuedDeliveries" class="flex items-start gap-2.5 rounded-ui border border-notice-line bg-notice px-4 py-3 text-[13px]" role="status">
                <Icon name="clock" :size="15" class="mt-px shrink-0 text-warn" />
                <span>Há entregas de webhooks à espera. O worker da fila está a correr? (<span class="font-mono text-[12.5px]">composer run dev</span>, ou o worker do servidor)</span>
            </p>

            <section v-if="secret" class="flex flex-col gap-2.5 rounded-ui border border-accent bg-accent-soft px-4.5 py-4" role="alert">
                <strong class="font-semibold">Segredo de assinatura: copie-o agora. Não voltará a ser mostrado.</strong>
                <div class="flex flex-wrap items-center gap-2">
                    <code class="min-w-0 flex-[1_1_420px] overflow-x-auto rounded-ui border border-control bg-surface px-3 py-2.5 font-mono text-[13px] whitespace-nowrap">{{ secret }}</code>
                    <button type="button" class="btn btn-primary" @click="copy">{{ copied ? 'Copiado' : 'Copiar' }}</button>
                </div>
                <span class="text-[13px] text-muted">Use-o para confirmar que os pedidos vêm deste CMS (cabeçalho <span class="font-mono text-ink">X-CMS-Signature</span>). O SDK tem <span class="font-mono text-ink">verifyWebhook()</span>.</span>
            </section>

            <div class="flex flex-col gap-2">
                <article v-for="hook in webhooks" :key="hook.id" class="card flex flex-col gap-3 p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex min-w-0 flex-col gap-1">
                            <span class="flex items-center gap-2 font-medium">
                                <span class="size-[7px] rounded-full" :class="statusColor(hook)"></span>
                                {{ hook.name }}
                            </span>
                            <span class="truncate font-mono text-xs text-muted">{{ hook.url }}</span>
                            <span class="flex flex-wrap gap-1 pt-1">
                                <span v-for="event in hook.events" :key="event" class="tag">{{ event === '*' ? 'todos os eventos' : event }}</span>
                            </span>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="btn px-2.5 py-1.5" @click="toggleLog(hook)">{{ openLog === hook.id ? 'Fechar registo' : 'Registo' }}</button>
                            <button type="button" class="btn px-2.5 py-1.5" :disabled="!hook.is_active" @click="test(hook)">Enviar teste</button>
                            <button type="button" class="btn px-2.5 py-1.5" @click="setActive(hook, !hook.is_active)">{{ hook.is_active ? 'Pausar' : 'Ativar' }}</button>
                            <button type="button" class="btn px-2.5 py-1.5" @click="rotate(hook)">Novo segredo</button>
                            <button type="button" class="btn btn-danger px-2.5 py-1.5" @click="remove(hook)">Apagar</button>
                        </div>
                    </div>
                    <p class="flex min-w-0 flex-wrap items-baseline gap-x-1.5 text-[13px] text-muted">
                        <template v-if="!hook.is_active">Pausado ·</template>
                        <template v-if="!lastDelivery(hook)">Ainda sem entregas</template>
                        <template v-else-if="lastDelivery(hook).ok">
                            Última entrega a {{ formatDate(lastDelivery(hook).created_at) }} · <span class="text-ok">recebida ({{ lastDelivery(hook).status_code }})</span>
                        </template>
                        <template v-else>
                            Última entrega a {{ formatDate(lastDelivery(hook).created_at) }} ·
                            <span class="text-danger">falhou{{ lastDelivery(hook).status_code ? ` (${lastDelivery(hook).status_code})` : ', sem resposta' }}</span>
                            <span v-if="lastDelivery(hook).error" class="max-w-full truncate" :title="lastDelivery(hook).error">· {{ lastDelivery(hook).error }}</span>
                        </template>
                    </p>

                    <div v-if="openLog === hook.id" class="overflow-x-auto border-t border-line pt-3">
                        <table class="table-cards w-full border-collapse text-[13px] md:min-w-[640px]">
                            <thead><tr><th class="th">Evento</th><th class="th">Resposta</th><th class="th">Tentativa</th><th class="th">Tempo</th><th class="th">Quando</th></tr></thead>
                            <tbody>
                                <tr v-for="d in deliveries" :key="d.id">
                                    <td class="td font-mono text-xs">{{ d.event }}</td>
                                    <td class="td">
                                        <span :class="d.status_code >= 200 && d.status_code < 300 ? 'text-ok' : 'text-danger'">{{ d.status_code ?? 'erro' }}</span>
                                        <span v-if="d.error" class="block max-w-72 truncate text-xs text-muted" :title="d.error">{{ d.error }}</span>
                                    </td>
                                    <td class="td font-mono text-xs"><span class="card-label font-sans">Tentativa </span>{{ d.attempt }}</td>
                                    <td class="td font-mono text-xs">{{ d.duration_ms }} ms</td>
                                    <td class="td text-muted">{{ formatDate(d.created_at) }}</td>
                                </tr>
                                <tr v-if="!deliveries.length"><td colspan="5" class="td py-6 text-center text-muted">Ainda não houve entregas.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </article>
                <p v-if="!webhooks.length" class="card p-8 text-center text-muted">Ainda não há webhooks.</p>
            </div>

            <form class="card flex flex-col gap-4 p-4" @submit.prevent="create">
                <h2 class="text-sm font-semibold">Novo webhook</h2>
                <div class="flex flex-wrap gap-3">
                    <label class="label flex-[1_1_200px]">Nome<input v-model="form.name" class="input font-normal" placeholder="Reconstruir site (Vercel)" required /><ErrorText :message="error?.field('name')" /></label>
                    <label class="label flex-[2_1_320px]">URL<input v-model="form.url" type="url" autocomplete="off" autocapitalize="off" spellcheck="false" class="input font-mono text-[13px] font-normal" placeholder="https://" required /><ErrorText :message="error?.field('url')" /></label>
                </div>
                <fieldset class="flex flex-col gap-2">
                    <legend class="pb-2 text-sm font-medium">Eventos</legend>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.all" type="checkbox" /> Todos os eventos</label>
                    <div v-if="!form.all" class="grid grid-cols-[repeat(auto-fill,minmax(200px,1fr))] gap-2">
                        <label v-for="event in EVENTS" :key="event" class="flex items-center gap-2 font-mono text-[13px]">
                            <input v-model="form.events" type="checkbox" :value="event" /> {{ event }}
                        </label>
                    </div>
                    <ErrorText :message="error?.field('events')" />
                </fieldset>
                <button class="btn btn-primary self-start" :disabled="busy">Criar webhook</button>
            </form>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api } from '../api';
import AppShell from '../components/AppShell.vue';
import ErrorText from '../components/ErrorText.vue';
import Icon from '../components/ui/Icon.vue';
import { formatDate, notify } from '../session';

const EVENTS = ['entry.created', 'entry.updated', 'entry.published', 'entry.unpublished', 'entry.deleted', 'page.created', 'page.updated', 'page.published', 'page.unpublished', 'page.deleted', 'collection.saved', 'collection.deleted', 'media.uploaded', 'media.deleted'];

const route = useRoute();
const siteId = computed(() => route.params.siteId);
const base = computed(() => `/sites/${siteId.value}/webhooks`);
const webhooks = ref([]);
const queuedDeliveries = ref(0);
const deliveries = ref([]);
const openLog = ref(null);
const secret = ref('');
const copied = ref(false);
const form = reactive({ name: '', url: '', all: false, events: ['entry.published', 'entry.unpublished', 'entry.deleted'] });
const error = ref(null);
const busy = ref(false);

/**
 * The latest attempt: last_delivery { ok, status_code, error, created_at }, or null.
 * Servers from before it sent last_status and last_delivery_at instead.
 */
function lastDelivery(hook) {
    if ('last_delivery' in hook) {
        return hook.last_delivery;
    }
    if (!hook.last_delivery_at) {
        return null;
    }
    const code = hook.last_status || null;
    return { ok: code >= 200 && code < 300, status_code: code, error: null, created_at: hook.last_delivery_at };
}

function statusColor(hook) {
    const last = lastDelivery(hook);
    if (!hook.is_active) {
        return 'border-[1.5px] border-muted';
    }
    if (!last) {
        return 'bg-faint';
    }
    return last.ok ? 'bg-ok' : 'bg-danger';
}

async function load() {
    const result = await api(base.value);
    // { data, meta: { queued_deliveries } }: deliveries waiting in the queue for over 2 minutes.
    webhooks.value = Array.isArray(result) ? result : result.data;
    queuedDeliveries.value = result.meta?.queued_deliveries ?? 0;
}

async function create() {
    busy.value = true;
    error.value = null;
    try {
        const result = await api(base.value, { method: 'POST', body: { name: form.name, url: form.url, events: form.all ? ['*'] : form.events } });
        secret.value = result.secret;
        copied.value = false;
        Object.assign(form, { name: '', url: '' });
        await load();
    } catch (e) {
        error.value = e;
    } finally {
        busy.value = false;
    }
}

async function copy() {
    await navigator.clipboard.writeText(secret.value);
    copied.value = true;
}

async function toggleLog(hook) {
    openLog.value = openLog.value === hook.id ? null : hook.id;
    if (openLog.value) {
        deliveries.value = await api(`${base.value}/${hook.id}/deliveries`);
    }
}

async function test(hook) {
    await api(`${base.value}/${hook.id}/test`, { method: 'POST' });
    notify('Teste enviado para a fila. Abra o registo daqui a uns segundos.');
}

async function setActive(hook, isActive) {
    await api(`${base.value}/${hook.id}`, { method: 'PATCH', body: { is_active: isActive } });
    await load();
}

async function rotate(hook) {
    if (!confirm('Criar um novo segredo? O anterior deixa de funcionar logo.')) {
        return;
    }
    secret.value = (await api(`${base.value}/${hook.id}/rotate-secret`, { method: 'POST' })).secret;
    copied.value = false;
}

async function remove(hook) {
    if (!confirm(`Apagar o webhook «${hook.name}»?`)) {
        return;
    }
    await api(`${base.value}/${hook.id}`, { method: 'DELETE' });
    await load();
}

watch(siteId, () => {
    secret.value = '';
    openLog.value = null;
    load();
}, { immediate: true });
</script>
