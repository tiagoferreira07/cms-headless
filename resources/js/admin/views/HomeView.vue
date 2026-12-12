<template>
    <p class="p-8 text-muted">A abrir…</p>
</template>

<script setup>
import { onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { can, loadCollections, session } from '../session';

const route = useRoute();
const router = useRouter();

/** Opens the first collection of the site (or the builder when there is none yet). */
onMounted(async () => {
    const siteId = route.params.siteId || session.sites[0]?.id;
    if (!siteId) {
        return router.replace({ name: 'sites' });
    }
    const collections = await loadCollections(siteId);
    if (collections.length) {
        return router.replace({ name: 'entries', params: { siteId, collectionId: collections[0].id } });
    }
    router.replace({ name: can(siteId, 'manage') ? 'collections' : 'media', params: { siteId } });
});
</script>
