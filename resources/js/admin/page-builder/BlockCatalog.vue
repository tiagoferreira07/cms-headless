<template>
    <div class="flex flex-col gap-4">
        <label class="flex items-center gap-2 rounded-ui border border-control bg-surface px-2.5 focus-within:border-accent focus-within:ring-2 focus-within:ring-accent/15">
            <Icon name="search" :size="14" class="text-muted" />
            <span class="sr-only">Procurar componentes</span>
            <input ref="search" v-model="q" type="search" enterkeyhint="search" placeholder="Procurar componentes" class="h-8 flex-1 bg-transparent text-[13px] outline-none" />
        </label>

        <section v-for="group in groups" :key="group.name" class="flex flex-col gap-2">
            <h3 class="eyebrow">{{ group.name }}</h3>
            <div class="grid grid-cols-2 gap-2">
                <button
                    v-for="definition in group.items"
                    :key="definition.type"
                    type="button"
                    class="group flex flex-col gap-1.5 rounded-ui border border-line bg-surface p-1.5 pb-2 text-left transition hover:border-control hover:shadow-[0_1px_3px_rgb(0_0_0/0.06)]"
                    :title="definition.description"
                    @click="$emit('pick', definition)"
                >
                    <span class="block rounded-[4px] bg-subtle p-1.5 transition-colors group-hover:bg-accent-soft"><BlockThumb :type="definition.type" /></span>
                    <span class="px-0.5 text-[12.5px] leading-tight font-medium">{{ definition.name }}</span>
                </button>
            </div>
        </section>
        <p v-if="!groups.length" class="py-6 text-center text-[13px] text-muted">Nenhum componente com “{{ q }}”.</p>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import Icon from '../components/ui/Icon.vue';
import BlockThumb from './BlockThumb.vue';

const props = defineProps({ catalog: { type: Array, required: true } });
defineEmits(['pick']);

const q = ref('');
const search = ref(null);

const groups = computed(() => {
    const needle = q.value.trim().toLowerCase();
    const map = new Map();
    for (const definition of props.catalog) {
        const haystack = `${definition.name} ${definition.description ?? ''} ${definition.category ?? ''}`.toLowerCase();
        if (needle && !haystack.includes(needle)) {
            continue;
        }
        const name = definition.category ?? 'Outros';
        map.set(name, [...(map.get(name) ?? []), definition]);
    }
    return [...map].map(([name, items]) => ({ name, items }));
});

onMounted(() => search.value?.focus());
</script>
