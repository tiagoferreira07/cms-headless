<template>
    <ul class="overflow-hidden rounded-ui border border-line">
        <li v-for="place in usage" :key="`${place.type}:${place.id}`" class="flex min-h-10 items-center gap-2.5 border-b border-line px-3 py-2 text-[13px] last:border-b-0">
            <Icon :name="ICONS[place.type] ?? 'folder'" :size="14" class="shrink-0 text-muted" />
            <span class="flex min-w-0 flex-1 flex-col leading-tight">
                <RouterLink
                    v-if="linkTo(place)"
                    :to="linkTo(place)"
                    :target="newTab ? '_blank' : undefined"
                    class="truncate font-medium underline decoration-control underline-offset-4 hover:decoration-ink"
                >
                    {{ place.label || 'Sem nome' }}
                </RouterLink>
                <span v-else class="truncate font-medium">{{ place.label || 'Sem nome' }}</span>
                <span class="text-xs text-muted">{{ kindOf(place) }}</span>
            </span>
            <Icon v-if="newTab && linkTo(place)" name="external" :size="13" class="shrink-0 text-faint" />
        </li>
    </ul>
</template>

<script setup>
import { can, session } from '../session';
import Icon from './ui/Icon.vue';

/**
 * Where a file is used, as GET …/media/{media}/usage and the 409 of DELETE
 * return it: [{ type: 'page' | 'entry' | 'settings', id, label, collection_id? }].
 * newTab opens the links in another tab (used inside editors, so nothing unsaved is lost).
 */
const props = defineProps({
    siteId: { type: String, required: true },
    usage: { type: Array, required: true },
    newTab: { type: Boolean, default: false },
});

const ICONS = { page: 'pages', entry: 'collection', settings: 'settings' };

function kindOf(place) {
    if (place.type === 'page') {
        return 'Página';
    }
    if (place.type === 'entry') {
        return session.collections.find((c) => c.id === place.collection_id)?.name ?? 'Registo';
    }
    if (place.type === 'settings') {
        return 'Definições do site';
    }
    return place.type;
}

/** Settings open only for those who manage the site; the rest see where, without a link. */
function linkTo(place) {
    const siteId = props.siteId;
    if (place.type === 'page') {
        return { name: 'page.edit', params: { siteId, pageId: place.id } };
    }
    if (place.type === 'entry' && place.collection_id) {
        return { name: 'entry.edit', params: { siteId, collectionId: place.collection_id, entryId: place.id } };
    }
    if (place.type === 'settings' && can(siteId, 'manage')) {
        return { name: 'settings', params: { siteId } };
    }
    return null;
}
</script>
