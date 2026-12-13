<template>
    <AppShell>
        <template #crumbs>
            <RouterLink v-if="collection && collection.kind !== 'singleton'" :to="{ name: 'entries', params: { siteId, collectionId } }" class="hover:text-ink">{{ collection.name }}</RouterLink>
            <span v-else>{{ collection?.name }}</span>
            <template v-if="collection?.kind !== 'singleton'">
                <span class="text-faint">/</span>
                <span class="text-ink">{{ isNew ? 'Novo registo' : title }}</span>
            </template>
        </template>
        <template #actions>
            <span class="pr-2 text-[13px] text-muted">{{ saveState }}</span>
            <button v-if="canEdit" type="button" class="btn btn-primary" :disabled="busy || !collection" @click="save">{{ busy ? 'A gravar…' : 'Gravar' }}</button>
        </template>

        <div v-if="collection" class="flex flex-wrap items-start gap-6">
            <form class="card flex min-w-0 flex-[999_1_520px] flex-col gap-5 p-6" @submit.prevent="save">
                <fieldset :disabled="!canEdit" class="contents">
                    <FieldInput
                        v-for="field in collection.fields"
                        :key="field.handle"
                        v-model="form.data[field.handle]"
                        :field="field"
                        :site-id="siteId"
                        :error="error?.field(`data.${field.handle}`)"
                    />
                    <p v-if="!collection.fields.length" class="text-muted">Esta coleção ainda não tem campos.</p>
                </fieldset>
                <ErrorText :message="error?.field('collection') || (error && !Object.keys(error.errors).length ? error.message : null)" />
            </form>

            <aside class="flex w-full min-w-0 flex-[1_1_280px] flex-col gap-4 md:max-w-80">
                <section class="card flex flex-col gap-3.5 p-4.5">
                    <h2 class="text-sm font-semibold">Publicação</h2>
                    <label class="label font-normal text-muted">
                        Estado
                        <select v-model="form.status" class="input" :disabled="!canEdit">
                            <option v-for="(label, value) in STATUS_LABELS" :key="value" :value="value">{{ label }}</option>
                        </select>
                    </label>
                    <label class="label font-normal text-muted">
                        Data de publicação
                        <input v-model="publishedLocal" type="datetime-local" class="input font-mono text-[13px]" :disabled="!canEdit" />
                        <span class="text-xs">Vazio = agora, ao publicar. Uma data futura agenda o registo.</span>
                        <ErrorText :message="error?.field('published_at')" />
                    </label>
                    <label v-if="collection.kind !== 'singleton'" class="label font-normal text-muted">
                        Slug
                        <input v-model="form.slug" autocomplete="off" autocapitalize="off" spellcheck="false" class="input font-mono text-[13px]" :placeholder="isNew ? 'gerado a partir do título' : ''" :disabled="!canEdit" />
                        <ErrorText :message="error?.field('slug')" />
                    </label>
                </section>

                <section v-if="!isNew" class="card flex flex-col gap-2.5 p-4.5">
                    <h2 class="text-sm font-semibold">Versões</h2>
                    <div v-for="(rev, index) in revisions.slice(0, 8)" :key="rev.id" class="flex items-center justify-between gap-2 text-[13px]">
                        <span>{{ rev.user?.name ?? 'Sistema' }} · {{ formatDate(rev.created_at) }}</span>
                        <span v-if="index === 0" class="text-muted">atual</span>
                        <button v-else-if="canEdit" type="button" class="text-accent hover:underline" @click="restore(rev)">Repor</button>
                    </div>
                </section>

                <button v-if="!isNew && canEdit" type="button" class="self-start py-2 text-[13px] text-danger hover:underline pointer-coarse:min-h-11" @click="destroy">Apagar registo</button>
            </aside>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, provide, reactive, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import { api } from '../api';
import AppShell from '../components/AppShell.vue';
import ErrorText from '../components/ErrorText.vue';
import FieldInput from '../components/FieldInput.vue';
import { FIELDS_READONLY } from '../fieldTypes';
import { can, entryTitle, formatDate, loadCollections, notify, STATUS_LABELS } from '../session';

const route = useRoute();
const router = useRouter();
const siteId = computed(() => route.params.siteId);
const collectionId = computed(() => route.params.collectionId);
const entryId = computed(() => route.params.entryId);
const isNew = computed(() => !entryId.value);
const canEdit = computed(() => can(siteId.value, 'edit'));
provide(FIELDS_READONLY, computed(() => !canEdit.value));

const collection = ref(null);
const revisions = ref([]);
const form = reactive({ status: 'draft', slug: '', published_at: null, data: {} });
const saved = ref('');
const busy = ref(false);
const error = ref(null);
const lastSavedAt = ref(null);

const base = computed(() => `/sites/${siteId.value}/collections/${collectionId.value}/entries`);
const snapshot = () => JSON.stringify(form);
const dirty = computed(() => saved.value !== '' && snapshot() !== saved.value);
const title = computed(() => (collection.value ? entryTitle(form, collection.value.fields) : ''));
const saveState = computed(() => {
    if (dirty.value) {
        return 'Alterações por gravar';
    }
    return lastSavedAt.value ? `Gravado às ${lastSavedAt.value}` : '';
});

const publishedLocal = computed({
    get: () => {
        if (!form.published_at) {
            return '';
        }
        const d = new Date(form.published_at);
        return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    },
    set: (v) => (form.published_at = v ? new Date(v).toISOString() : null),
});

function fill(entry) {
    const data = {};
    for (const field of collection.value.fields) {
        data[field.handle] = entry?.data?.[field.handle] ?? (field.type === 'boolean' ? false : null);
    }
    Object.assign(form, {
        status: entry?.status ?? 'draft',
        slug: entry?.slug ?? '',
        published_at: entry?.published_at ?? null,
        data,
    });
    saved.value = snapshot();
}

async function load() {
    error.value = null;
    const collections = await loadCollections(siteId.value);
    collection.value = collections.find((c) => c.id === collectionId.value) ?? (await api(`/sites/${siteId.value}/collections/${collectionId.value}`));

    if (isNew.value) {
        fill(null);
        revisions.value = [];
        return;
    }
    const [entry, revs] = await Promise.all([api(`${base.value}/${entryId.value}`), api(`${base.value}/${entryId.value}/revisions`)]);
    fill(entry);
    revisions.value = revs;
}

async function save() {
    busy.value = true;
    error.value = null;
    const body = { status: form.status, published_at: form.published_at, data: form.data };
    if (form.slug || !isNew.value) {
        body.slug = form.slug || null;
    }
    try {
        const entry = isNew.value
            ? await api(base.value, { method: 'POST', body })
            : await api(`${base.value}/${entryId.value}`, { method: 'PATCH', body });
        lastSavedAt.value = new Intl.DateTimeFormat('pt-PT', { timeStyle: 'short' }).format(new Date());
        fill(entry);
        notify('Registo gravado.');
        loadCollections(siteId.value, true); // refresh the counts in the menu
        if (isNew.value) {
            router.replace({ name: 'entry.edit', params: { siteId: siteId.value, collectionId: collectionId.value, entryId: entry.id } });
        } else {
            revisions.value = await api(`${base.value}/${entryId.value}/revisions`);
        }
    } catch (e) {
        error.value = e;
        notify(Object.keys(e.errors).length ? 'Há campos por corrigir.' : e.message, 'error');
    } finally {
        busy.value = false;
    }
}

async function restore(revision) {
    if (!confirm('Repor esta versão? A versão atual continua no histórico.')) {
        return;
    }
    fill(await api(`${base.value}/${entryId.value}/revisions/${revision.id}/restore`, { method: 'POST' }));
    revisions.value = await api(`${base.value}/${entryId.value}/revisions`);
    notify('Versão reposta.');
}

async function destroy() {
    if (!confirm('Apagar este registo? Fica no Caixote, de onde o pode repor.')) {
        return;
    }
    await api(`${base.value}/${entryId.value}`, { method: 'DELETE' });
    saved.value = snapshot();
    notify('Registo apagado.');
    loadCollections(siteId.value, true);
    router.push({ name: 'entries', params: { siteId: siteId.value, collectionId: collectionId.value } });
}

onBeforeRouteLeave(() => !dirty.value || confirm('Há alterações por gravar. Sair mesmo assim?'));

const warnOnClose = (event) => {
    if (dirty.value) {
        event.preventDefault();
    }
};
onMounted(() => window.addEventListener('beforeunload', warnOnClose));
onBeforeUnmount(() => window.removeEventListener('beforeunload', warnOnClose));

watch([collectionId, entryId], () => load(), { immediate: true });
</script>
