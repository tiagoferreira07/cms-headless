<template>
    <AppShell>
        <template #crumbs>
            <RouterLink :to="{ name: 'collections', params: { siteId } }" class="hover:text-ink">Coleções</RouterLink>
            <span class="text-faint">/</span>
            <span class="text-ink">{{ isNew ? 'Nova coleção' : form.name }}</span>
        </template>
        <template #actions>
            <RouterLink v-if="!isNew" :to="{ name: 'entries', params: { siteId, collectionId } }" class="btn">Ver registos</RouterLink>
            <button type="button" class="btn btn-primary" :disabled="busy" @click="save">{{ busy ? 'A gravar…' : isNew ? 'Criar coleção' : 'Gravar alterações' }}</button>
        </template>

        <div class="flex flex-wrap items-start gap-6">
            <section class="flex min-w-0 flex-[999_1_520px] flex-col gap-4">
                <div class="card flex flex-wrap gap-3.5 p-4.5">
                    <label class="label flex-[2_1_200px]">
                        Nome
                        <input v-model="form.name" class="input font-normal" placeholder="Projetos" @input="autoHandle" />
                        <ErrorText :message="error?.field('name')" />
                    </label>
                    <label class="label flex-[1_1_160px]">
                        Handle
                        <input v-model="form.handle" autocomplete="off" autocapitalize="off" spellcheck="false" class="input font-mono text-[13px] font-normal" placeholder="projetos" @input="handleTouched = true" />
                        <ErrorText :message="error?.field('handle')" />
                    </label>
                    <label class="label flex-[1_1_160px]">
                        Tipo
                        <select v-model="form.kind" class="input font-normal" :disabled="!isNew">
                            <option value="collection">Coleção (vários)</option>
                            <option value="singleton">Singleton (um)</option>
                        </select>
                    </label>
                    <label v-if="form.kind === 'collection'" class="label flex-[1_1_160px]">
                        Slug a partir de
                        <select v-model="form.slug_from" class="input font-normal">
                            <option value="">— Nenhum —</option>
                            <option v-for="f in form.fields.filter((f) => f.type === 'text')" :key="f.key" :value="f.handle">{{ f.handle }}</option>
                        </select>
                        <ErrorText :message="error?.field('settings.slug_from')" />
                    </label>
                </div>

                <div class="flex items-baseline justify-between">
                    <h2 class="text-[15px] font-semibold">Campos <span class="font-normal text-muted">{{ form.fields.length }}</span></h2>
                    <span class="text-[13px] text-muted">Arraste ou use ↑ ↓ para mudar a ordem</span>
                </div>

                <div class="flex flex-col gap-1.5">
                    <div
                        v-for="(field, index) in form.fields"
                        :key="field.key"
                        draggable="true"
                        class="flex min-h-12 items-center gap-3.5 rounded-ui border px-3.5 py-2"
                        :class="[selectedKey === field.key ? 'border-accent bg-accent-soft' : 'border-line bg-surface', dragKey === field.key ? 'opacity-50' : '', fieldHasError(index) ? 'border-danger' : '']"
                        @dragstart="dragKey = field.key"
                        @dragend="dragKey = null"
                        @dragover.prevent="dragOver(index)"
                    >
                        <svg aria-hidden="true" width="12" height="16" viewBox="0 0 12 16" class="shrink-0 cursor-grab fill-muted"><circle cx="3" cy="3" r="1.3" /><circle cx="9" cy="3" r="1.3" /><circle cx="3" cy="8" r="1.3" /><circle cx="9" cy="8" r="1.3" /><circle cx="3" cy="13" r="1.3" /><circle cx="9" cy="13" r="1.3" /></svg>
                        <button type="button" class="flex min-w-0 flex-1 items-center gap-3.5 self-stretch text-left pointer-coarse:min-h-11" @click="selectedKey = field.key">
                            <span class="min-w-0 flex-1 truncate font-medium">{{ field.label || 'Sem etiqueta' }}</span>
                            <span v-if="field.is_required" class="text-xs font-medium text-accent">obrigatório</span>
                            <span class="hidden min-w-24 font-mono text-xs text-muted sm:inline">{{ field.handle }}</span>
                            <span class="tag">{{ field.type }}</span>
                        </button>
                        <span class="flex gap-1">
                            <button type="button" class="rounded px-1.5 text-muted hover:text-ink disabled:opacity-30 pointer-coarse:size-11" :disabled="index === 0" aria-label="Subir campo" @click="move(index, -1)">↑</button>
                            <button type="button" class="rounded px-1.5 text-muted hover:text-ink disabled:opacity-30 pointer-coarse:size-11" :disabled="index === form.fields.length - 1" aria-label="Descer campo" @click="move(index, 1)">↓</button>
                        </span>
                    </div>
                    <p v-if="!form.fields.length" class="rounded-ui border border-line bg-surface p-6 text-center text-muted">Adicione o primeiro campo abaixo.</p>
                    <ErrorText :message="error?.field('fields')" />
                </div>

                <div class="flex flex-col gap-2 rounded-ui border border-dashed border-control p-3.5">
                    <span class="text-[13px] text-muted">Adicionar campo</span>
                    <div class="flex flex-wrap gap-1.5">
                        <button v-for="t in FIELD_TYPES" :key="t.type" type="button" class="rounded-ui border border-line bg-surface px-2.5 py-1.5 text-[13px] hover:border-ink pointer-coarse:min-h-11" :title="t.type" @click="addField(t.type)">
                            + {{ t.label }}
                        </button>
                    </div>
                </div>

                <button v-if="!isNew" type="button" class="self-start py-2 text-[13px] text-danger hover:underline pointer-coarse:min-h-11" @click="destroy">Apagar coleção e todos os registos</button>
            </section>

            <aside class="flex w-full min-w-0 flex-[1_1_300px] flex-col gap-4 md:max-w-90">
                <section v-if="selected" class="card flex flex-col gap-3.5 p-4.5">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold">Campo: {{ selected.label || '…' }}</h2>
                        <span class="tag">{{ selected.type }}</span>
                    </div>
                    <label class="label font-normal text-muted">
                        Etiqueta
                        <input v-model="selected.label" class="input" @input="autoFieldHandle(selected)" />
                        <ErrorText :message="fieldError('label')" />
                    </label>
                    <label class="label font-normal text-muted">
                        Handle (nome na API)
                        <input v-model="selected.handle" autocomplete="off" autocapitalize="off" spellcheck="false" class="input font-mono text-[13px]" @input="selected.handleTouched = true" />
                        <ErrorText :message="fieldError('handle')" />
                    </label>

                    <template v-if="selected.type === 'text' || selected.type === 'textarea'">
                        <label class="label font-normal text-muted">Máximo de caracteres<input v-model.number="selected.options.max" type="number" min="1" class="input font-mono" :placeholder="selected.type === 'text' ? '255' : '10000'" /></label>
                    </template>
                    <template v-if="selected.type === 'number'">
                        <div class="flex gap-2">
                            <label class="label flex-1 font-normal text-muted">Mínimo<input v-model.number="selected.options.min" type="number" class="input font-mono" /></label>
                            <label class="label flex-1 font-normal text-muted">Máximo<input v-model.number="selected.options.max" type="number" class="input font-mono" /></label>
                        </div>
                        <label class="flex items-center gap-2 text-[13px]"><input v-model="selected.options.integer" type="checkbox" /> Só números inteiros</label>
                    </template>
                    <template v-if="selected.type === 'select'">
                        <label class="label font-normal text-muted">
                            Opções, uma por linha
                            <textarea :value="(selected.options.choices ?? []).join('\n')" rows="4" class="input font-mono text-[13px]" @input="selected.options.choices = $event.target.value.split('\n').map((s) => s.trim()).filter(Boolean)"></textarea>
                            <ErrorText :message="fieldError('options.choices')" />
                        </label>
                    </template>
                    <template v-if="selected.type === 'media'">
                        <label class="label font-normal text-muted">
                            Aceita
                            <select v-model="selected.options.accept" class="input"><option v-for="option in MEDIA_ACCEPT" :key="option.value" :value="option.value">{{ option.label }}</option></select>
                            <ErrorText :message="fieldError('options.accept')" />
                        </label>
                    </template>
                    <template v-if="selected.type === 'relation'">
                        <label class="label font-normal text-muted">
                            Liga a registos de
                            <select v-model="selected.options.collection" class="input">
                                <option value="" disabled>Escolha uma coleção</option>
                                <option v-for="c in session.collections" :key="c.id" :value="c.handle">{{ c.name }}</option>
                            </select>
                            <ErrorText :message="fieldError('options.collection')" />
                        </label>
                    </template>
                    <template v-if="selected.type === 'blocks'">
                        <label class="label font-normal text-muted">
                            Tipos de bloco permitidos, separados por vírgula
                            <input :value="(selected.options.blocks ?? []).join(', ')" class="input font-mono text-[13px]" placeholder="texto, imagem, galeria" @change="selected.options.blocks = $event.target.value.split(',').map((s) => s.trim()).filter(Boolean)" />
                        </label>
                    </template>
                    <label v-if="['select', 'media', 'relation'].includes(selected.type)" class="flex items-center gap-2 text-[13px]"><input v-model="selected.options.multiple" type="checkbox" /> Permitir vários valores</label>

                    <label class="flex items-center gap-2 text-[13px]"><input v-model="selected.is_required" type="checkbox" /> Obrigatório</label>
                    <label v-if="['text', 'email', 'url', 'number'].includes(selected.type)" class="flex items-center gap-2 text-[13px]"><input v-model="selected.is_unique" type="checkbox" /> Valor único na coleção</label>
                    <p v-if="selected.saved && selected.type !== selected.originalType" class="text-[13px] text-accent">Mudar o tipo pode tornar inválidos os valores já guardados.</p>
                    <button type="button" class="self-start py-1 text-[13px] text-danger hover:underline pointer-coarse:min-h-11" @click="removeField(selected)">Remover campo</button>
                </section>

                <section class="flex flex-col gap-2.5 rounded-ui bg-code p-4 text-[#e8e8e4]">
                    <span class="font-mono text-xs text-[#b5b5af]">GET /api/v1/content/{{ form.handle || '…' }}{{ form.kind === 'singleton' ? '' : '/…' }}</span>
                    <pre class="overflow-x-auto font-mono text-xs leading-relaxed whitespace-pre-wrap">{{ preview }}</pre>
                </section>
            </aside>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import { api } from '../api';
import AppShell from '../components/AppShell.vue';
import ErrorText from '../components/ErrorText.vue';
import { defaultOptions, exampleValue, FIELD_TYPES, MEDIA_ACCEPT } from '../fieldTypes';
import { loadCollections, notify, session } from '../session';
import { slugify } from '../text';

const route = useRoute();
const router = useRouter();
const siteId = computed(() => route.params.siteId);
const collectionId = computed(() => route.params.collectionId);
const isNew = computed(() => !collectionId.value);

let nextKey = 1;
const form = reactive({ name: '', handle: '', kind: 'collection', slug_from: '', fields: [] });
const selectedKey = ref(null);
const dragKey = ref(null);
const handleTouched = ref(false);
const busy = ref(false);
const error = ref(null);
const saved = ref('');

const selected = computed(() => form.fields.find((f) => f.key === selectedKey.value));
const selectedIndex = computed(() => form.fields.indexOf(selected.value));
const dirty = computed(() => saved.value !== '' && saved.value !== JSON.stringify(form));

const preview = computed(() => {
    const data = Object.fromEntries(form.fields.map((f) => [f.handle || '…', exampleValue(f)]));
    const entry = form.kind === 'singleton'
        ? { id: '01a2…', data }
        : { id: '01a2…', slug: form.slug_from ? 'exemplo-de-slug' : null, published_at: '2026-12-12T14:02:00Z', data };
    return JSON.stringify({ data: entry }, null, 2);
});

function toForm(field) {
    return {
        key: nextKey++,
        handle: field.handle,
        label: field.label,
        type: field.type,
        options: { ...(field.options && !Array.isArray(field.options) ? field.options : {}) },
        is_required: !!field.is_required,
        is_unique: !!field.is_unique,
        saved: !!field.id,
        originalType: field.type,
        handleTouched: true,
    };
}

async function load() {
    error.value = null;
    await loadCollections(siteId.value, true);
    if (isNew.value) {
        Object.assign(form, { name: '', handle: '', kind: 'collection', slug_from: '', fields: [] });
        handleTouched.value = false;
    } else {
        const c = await api(`/sites/${siteId.value}/collections/${collectionId.value}`);
        Object.assign(form, {
            name: c.name,
            handle: c.handle,
            kind: c.kind,
            slug_from: c.settings?.slug_from ?? '',
            fields: c.fields.map(toForm),
        });
        handleTouched.value = true;
    }
    selectedKey.value = form.fields[0]?.key ?? null;
    saved.value = JSON.stringify(form);
}

function autoHandle() {
    if (!handleTouched.value) {
        form.handle = slugify(form.name);
    }
}

function autoFieldHandle(field) {
    if (!field.handleTouched) {
        field.handle = slugify(field.label);
    }
}

function addField(type) {
    const label = FIELD_TYPES.find((t) => t.type === type).label;
    let handle = slugify(label);
    for (let i = 2; form.fields.some((f) => f.handle === handle); i++) {
        handle = `${slugify(label)}_${i}`;
    }
    const field = { key: nextKey++, handle, label, type, options: defaultOptions(type), is_required: false, is_unique: false, saved: false, originalType: type, handleTouched: false };
    form.fields.push(field);
    selectedKey.value = field.key;
}

function removeField(field) {
    if (field.saved && !confirm(`Remover «${field.label}»? Os valores deste campo deixam de aparecer na API.`)) {
        return;
    }
    form.fields.splice(form.fields.indexOf(field), 1);
    selectedKey.value = form.fields[0]?.key ?? null;
}

function move(index, delta) {
    const [field] = form.fields.splice(index, 1);
    form.fields.splice(index + delta, 0, field);
}

function dragOver(index) {
    const from = form.fields.findIndex((f) => f.key === dragKey.value);
    if (from !== -1 && from !== index) {
        move(from, index - from);
    }
}

function fieldError(key) {
    return error.value?.field(`fields.${selectedIndex.value}.${key}`) ?? null;
}

function fieldHasError(index) {
    return Object.keys(error.value?.errors ?? {}).some((k) => k.startsWith(`fields.${index}.`));
}

async function save() {
    busy.value = true;
    error.value = null;
    const body = {
        name: form.name,
        handle: form.handle,
        settings: { slug_from: form.kind === 'collection' ? form.slug_from || null : null },
        fields: form.fields.map((f) => ({
            handle: f.handle,
            label: f.label,
            type: f.type,
            options: Object.fromEntries(Object.entries(f.options).filter(([, v]) => v !== '' && v !== null && v !== undefined)),
            is_required: f.is_required,
            is_unique: f.is_unique,
        })),
    };
    if (isNew.value) {
        body.kind = form.kind;
    }
    try {
        const c = isNew.value
            ? await api(`/sites/${siteId.value}/collections`, { method: 'POST', body })
            : await api(`/sites/${siteId.value}/collections/${collectionId.value}`, { method: 'PUT', body });
        saved.value = JSON.stringify(form);
        notify(isNew.value ? 'Coleção criada.' : 'Coleção gravada.');
        await loadCollections(siteId.value, true);
        if (isNew.value) {
            router.replace({ name: 'collection.edit', params: { siteId: siteId.value, collectionId: c.id } });
        } else {
            await load();
        }
    } catch (e) {
        error.value = e;
        const firstFieldError = Object.keys(e.errors).find((k) => k.startsWith('fields.'));
        if (firstFieldError) {
            selectedKey.value = form.fields[Number(firstFieldError.split('.')[1])]?.key ?? selectedKey.value;
        }
        notify(Object.keys(e.errors).length ? 'Há campos por corrigir.' : e.message, 'error');
    } finally {
        busy.value = false;
    }
}

async function destroy() {
    if (prompt(`Isto apaga a coleção e todos os registos. Escreva «${form.handle}» para confirmar.`) !== form.handle) {
        return;
    }
    await api(`/sites/${siteId.value}/collections/${collectionId.value}`, { method: 'DELETE' });
    saved.value = JSON.stringify(form);
    await loadCollections(siteId.value, true);
    notify('Coleção apagada.');
    router.push({ name: 'collections', params: { siteId: siteId.value } });
}

onBeforeRouteLeave(() => !dirty.value || confirm('Há alterações por gravar. Sair mesmo assim?'));

watch(collectionId, () => load(), { immediate: true });
</script>
