<template>
    <p v-if="missingSite" class="p-8 text-muted">
        Ainda não tens acesso ao site. Pede a um administrador que te adicione como membro.
    </p>
    <p v-else class="p-8 text-muted">A abrir…</p>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { session } from '../session';

const route = useRoute();
const router = useRouter();
const missingSite = ref(false);

/** Each install has one site: opens its pages, the first thing an editor looks for. */
onMounted(() => {
    const siteId = route.params.siteId || session.sites[0]?.id;
    if (!siteId) {
        missingSite.value = true;
        return;
    }
    router.replace({ name: 'pages', params: { siteId } });
});
</script>
