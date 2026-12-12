<template>
    <p v-if="missingSite" class="p-8 text-muted">
        Ainda não tens acesso ao site. Pede a um administrador que te adicione como membro.
    </p>
    <p v-else class="p-8 text-muted">A abrir…</p>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { can, loadCollections, session } from '../session';

const route = useRoute();
const router = useRouter();
const missingSite = ref(false);

/** Each install has one site: opens its first collection (or the builder when there is none yet). */
onMounted(async () => {
    const siteId = route.params.siteId || session.sites[0]?.id;
    if (!siteId) {
        missingSite.value = true;
        return;
    }
    const collections = await loadCollections(siteId);
    if (collections.length) {
        return router.replace({ name: 'entries', params: { siteId, collectionId: collections[0].id } });
    }
    router.replace({ name: can(siteId, 'manage') ? 'collections' : 'media', params: { siteId } });
});
</script>
