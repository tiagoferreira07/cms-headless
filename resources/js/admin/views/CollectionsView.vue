<template>
    <AppShell>
        <template #crumbs><span class="text-ink">Coleções</span></template>
        <template #actions>
            <RouterLink :to="{ name: 'collection.new', params: { siteId } }" class="btn btn-primary">Nova coleção</RouterLink>
        </template>

        <div class="flex flex-col gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">Coleções</h1>
            <span class="text-muted">Os tipos de conteúdo deste site. Cada coleção tem o seu endpoint na API.</span>
        </div>

        <div class="card overflow-x-auto">
            <table class="table-cards w-full border-collapse text-sm md:min-w-[640px]">
                <thead>
                    <tr><th class="th">Nome</th><th class="th">Handle</th><th class="th">Tipo</th><th class="th">Campos</th><th class="th">Registos</th></tr>
                </thead>
                <tbody>
                    <tr v-for="c in session.collections" :key="c.id" class="hover:bg-subtle">
                        <td class="td font-medium">
                            <RouterLink :to="{ name: 'collection.edit', params: { siteId, collectionId: c.id } }">{{ c.name }}</RouterLink>
                        </td>
                        <td class="td font-mono text-[13px]">{{ c.handle }}</td>
                        <td class="td">{{ c.kind === 'singleton' ? 'Singleton' : 'Coleção' }}</td>
                        <td class="td font-mono text-[13px]"><span class="card-label font-sans">Campos </span>{{ c.fields.length }}</td>
                        <td class="td font-mono text-[13px]"><span class="card-label font-sans">Registos </span>{{ c.entries_count }}</td>
                    </tr>
                    <tr v-if="!session.collections.length">
                        <td colspan="5" class="td py-10 text-center text-muted">Ainda não há coleções. Crie a primeira, por exemplo «Projetos» ou «Blog».</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import AppShell from '../components/AppShell.vue';
import { loadCollections, session } from '../session';

const route = useRoute();
const siteId = computed(() => route.params.siteId);

onMounted(() => loadCollections(siteId.value, true));
</script>
