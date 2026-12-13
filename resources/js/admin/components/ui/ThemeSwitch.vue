<template>
    <div role="radiogroup" aria-label="Aspeto do painel" class="flex rounded-ui bg-hover p-0.5">
        <button
            v-for="option in OPTIONS"
            :key="option.value"
            type="button"
            role="radio"
            class="flex h-6 flex-1 items-center justify-center rounded-[4px] transition-colors pointer-coarse:h-11"
            :class="theme === option.value ? 'bg-surface text-ink shadow-[0_1px_2px_rgb(0_0_0/0.12)]' : 'text-muted hover:text-ink'"
            :title="option.label"
            :aria-label="option.label"
            :aria-checked="theme === option.value"
            @click="setTheme(option.value)"
        >
            <Icon :name="option.icon" :size="14" />
        </button>
    </div>
</template>

<script setup>
import { setTheme, theme } from '../../theme';
import Icon from './Icon.vue';

const OPTIONS = [
    { value: 'light', label: 'Claro', icon: 'sun' },
    { value: 'system', label: 'Automático (como o computador)', icon: 'desktop' },
    { value: 'dark', label: 'Escuro', icon: 'moon' },
];
</script>
