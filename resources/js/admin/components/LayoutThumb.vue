<template>
    <span aria-hidden="true" class="relative block shrink-0 overflow-hidden" :class="compact ? 'h-10 w-14 rounded-[6px]' : 'h-[72px] w-full rounded-[7px]'">
        <!-- The compact one (phones) is the same drawing at half size. -->
        <span class="absolute top-0 left-0 block" :class="[compact ? 'h-20 w-28 origin-top-left scale-50' : 'size-full', kind === 'header' && layout === 'flutuante' ? 'bg-thumb-photo' : 'bg-thumb-canvas']">
            <template v-if="kind === 'header'">
                <span v-if="layout === 'classico'" class="absolute inset-x-0 top-0 flex h-[22px] items-center gap-[5px] border-b border-thumb-line bg-thumb-paper px-2">
                    <span class="mr-auto h-1.5 w-7 rounded-[2px] bg-thumb-ink"></span>
                    <span v-for="n in 3" :key="n" class="h-1 w-[11px] rounded-[2px] bg-thumb-faint"></span>
                    <span class="h-[9px] w-[18px] rounded-[2px] bg-thumb-ink"></span>
                </span>
                <span v-else-if="layout === 'centrado'" class="absolute inset-x-0 top-0 flex h-8 flex-col items-center justify-center gap-[5px] border-b border-thumb-line bg-thumb-paper">
                    <span class="h-[7px] w-9 rounded-[2px] bg-thumb-ink"></span>
                    <span class="flex gap-[5px]"><span v-for="n in 4" :key="n" class="h-1 w-[11px] rounded-[2px] bg-thumb-faint"></span></span>
                </span>
                <span v-else-if="layout === 'flutuante'" class="absolute inset-x-2 top-[7px] flex h-[18px] items-center gap-[5px] rounded-[5px] bg-thumb-paper pr-[5px] pl-[7px] shadow-[0_2px_6px_rgb(0_0_0/0.12)]">
                    <span class="mr-auto h-[5px] w-6 rounded-[2px] bg-thumb-ink"></span>
                    <span v-for="n in 3" :key="n" class="h-1 w-2.5 rounded-[2px] bg-thumb-faint"></span>
                    <span class="ml-auto h-2 w-4 rounded-[2px] bg-thumb-ink"></span>
                </span>
                <template v-else-if="layout === 'ecra-inteiro'">
                    <span class="absolute inset-x-0 top-0 flex h-[22px] items-center border-b border-thumb-line bg-thumb-paper px-2">
                        <span class="mr-auto h-1.5 w-7 rounded-[2px] bg-thumb-ink"></span>
                        <span class="h-[11px] w-6 rounded-[6px] border-[1.5px] border-thumb-ink"></span>
                    </span>
                    <span class="absolute top-[30px] bottom-0 left-1/2 flex w-[46%] flex-col gap-1 rounded-tl-[4px] bg-thumb-ink px-2 py-1.5">
                        <span v-for="width in [60, 45, 55]" :key="width" class="h-[5px] rounded-[2px] bg-thumb-paper" :style="{ width: `${width}%` }"></span>
                    </span>
                </template>
            </template>

            <template v-else>
                <span v-if="layout === 'simples'" class="absolute inset-x-0 bottom-0 flex h-5 items-center gap-[5px] border-t border-thumb-line px-2" :class="band">
                    <span class="mr-auto h-[5px] w-[26px] rounded-[2px]" :class="strong"></span>
                    <span v-for="n in 3" :key="n" class="h-1 w-[11px] rounded-[2px] bg-thumb-faint"></span>
                    <span class="ml-auto h-1 w-[18px] rounded-[2px] bg-thumb-faint"></span>
                </span>
                <span v-else-if="layout === 'colunas'" class="absolute inset-x-0 bottom-0 flex h-10 gap-2.5 border-t border-thumb-line px-2 py-[7px]" :class="band">
                    <span class="flex flex-[1.3] flex-col gap-1">
                        <span class="h-[5px] w-[70%] rounded-[2px]" :class="strong"></span>
                        <span class="h-[3px] w-[90%] rounded-[2px] bg-thumb-faint"></span>
                    </span>
                    <span v-for="(column, index) in COLUMNS" :key="index" class="flex flex-1 flex-col gap-1">
                        <span v-for="width in column" :key="width" class="h-[3px] rounded-[2px] bg-thumb-faint" :style="{ width: `${width}%` }"></span>
                    </span>
                </span>
                <span v-else-if="layout === 'grande'" class="absolute inset-x-0 bottom-0 flex h-[58px] flex-col gap-[5px] overflow-hidden border-t border-thumb-line px-2 pt-[7px]" :class="band">
                    <span class="h-2 w-[46%] rounded-[2px]" :class="strong"></span>
                    <span class="flex gap-2"><span v-for="n in 3" :key="n" class="h-[3px] w-[14%] rounded-[2px] bg-thumb-faint"></span></span>
                    <span class="mt-auto h-4 w-full rounded-t-[3px]" :class="strong"></span>
                </span>
            </template>
        </span>
    </span>
</template>

<script setup>
import { computed } from 'vue';

/**
 * A small drawing of a header or footer layout (App\Support\Appearance), for the choice cards of
 * the Aparência screen. A layout it does not know draws as an empty page.
 */
const props = defineProps({
    kind: { type: String, required: true, validator: (value) => ['header', 'footer'].includes(value) },
    layout: { type: String, default: null },
    /** Footer on a dark background. */
    dark: { type: Boolean, default: false },
    /** Half size, for the list rows on a phone. */
    compact: { type: Boolean, default: false },
});

/** Widths of the link lines in the three columns of "Colunas". */
const COLUMNS = [
    [60, 80, 70],
    [75, 60],
    [80, 55],
];

const band = computed(() => (props.dark ? 'bg-thumb-ink' : 'bg-thumb-paper'));
const strong = computed(() => (props.dark ? 'bg-thumb-paper' : 'bg-thumb-ink'));
</script>
