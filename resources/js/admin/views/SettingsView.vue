<template>
    <AppShell>
        <template #crumbs>
            <span>Site</span><Icon name="chevronRight" :size="12" class="text-faint" /><span class="text-ink">Definições</span>
        </template>
        <template #actions>
            <span v-if="dirty" class="text-xs text-muted">Alterações por gravar</span>
            <button type="button" class="btn btn-primary" :disabled="busy || !dirty" @click="save">Gravar</button>
        </template>

        <div class="flex flex-col gap-1">
            <h1 class="text-[22px] font-semibold tracking-[-0.01em]">Definições do site</h1>
            <p class="text-[13px] text-muted">O que se repete em todas as páginas: identidade, contactos, redes e motores de busca.</p>
        </div>

        <p v-if="loadError" class="text-[13px] text-danger" role="alert">Não foi possível carregar as definições: {{ loadError }}</p>

        <div v-if="settings" class="flex items-start gap-10">
            <nav aria-label="Secções" class="sticky top-6 hidden w-44 shrink-0 flex-col gap-px lg:flex">
                <a v-for="group in groups" :key="group.handle" :href="`#${group.handle}`" class="rounded-ui px-2 py-1.5 text-[13px] text-muted hover:bg-hover hover:text-ink">{{ group.label }}</a>
            </nav>

            <form class="flex max-w-2xl min-w-0 flex-1 flex-col" @submit.prevent="save">
                <section v-for="group in groups" :id="group.handle" :key="group.handle" class="grid scroll-mt-6 gap-x-8 gap-y-4 border-b border-line py-7 first:pt-2 last:border-b-0 md:grid-cols-[200px_1fr]">
                    <div class="flex flex-col gap-1">
                        <h2 class="text-[14px] font-semibold">{{ group.label }}</h2>
                        <p v-if="group.description" class="text-[13px] text-muted">{{ group.description }}</p>
                    </div>
                    <fieldset :disabled="!canManage" class="flex min-w-0 flex-col gap-4">
                        <FieldInput
                            v-for="field in group.fields"
                            :key="field.handle"
                            v-model="values[field.handle]"
                            :field="field"
                            :site-id="siteId"
                            :show-handle="false"
                            :error="error?.field(`values.${field.handle}`)"
                        />
                    </fieldset>
                </section>
            </form>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, nextTick, provide, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AppShell from '../components/AppShell.vue';
import FieldInput from '../components/FieldInput.vue';
import Icon from '../components/ui/Icon.vue';
import { FIELDS_READONLY } from '../fieldTypes';
import { getSettings, saveSettings } from '../page-builder/pagesApi';
import { can, notify } from '../session';

const route = useRoute();
const siteId = computed(() => route.params.siteId);
const canManage = computed(() => can(siteId.value, 'manage'));
provide(FIELDS_READONLY, computed(() => !canManage.value));

const settings = ref(null);
const values = ref({});
const savedJson = ref('');
const busy = ref(false);
const error = ref(null);
const loadError = ref(null);

/** The header and the footer (screen "appearance") have their own screen, Aparência. */
const groups = computed(() => (settings.value?.groups ?? []).filter((group) => (group.screen ?? 'settings') === 'settings'));
/** Only the values of this screen are saved, so an Aparência saved meanwhile is not undone. */
const screenValues = computed(() => Object.fromEntries(groups.value.flatMap((group) => group.fields).map((field) => [field.handle, values.value[field.handle] ?? null])));

const dirty = computed(() => JSON.stringify(screenValues.value) !== savedJson.value);

async function load() {
    loadError.value = null;
    try {
        settings.value = await getSettings(siteId.value);
        values.value = { ...settings.value.values };
        savedJson.value = JSON.stringify(screenValues.value);
    } catch (e) {
        loadError.value = e.message;
        return;
    }
    // A link to a section (#contacts, from Aparência) opens there.
    if (route.hash) {
        await nextTick();
        document.getElementById(route.hash.slice(1))?.scrollIntoView();
    }
}

async function save() {
    busy.value = true;
    error.value = null;
    try {
        // The server answers with the values as stored (colours in lower case, for example).
        const saved = await saveSettings(siteId.value, screenValues.value);
        values.value = { ...saved.values };
        savedJson.value = JSON.stringify(screenValues.value);
        notify('Definições gravadas.');
    } catch (e) {
        error.value = e;
        notify(e.status === 422 ? 'Há campos por corrigir.' : e.message, 'error');
    } finally {
        busy.value = false;
    }
}

watch(siteId, (id) => id && load(), { immediate: true });
</script>
