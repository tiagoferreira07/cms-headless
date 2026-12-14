<template>
    <!-- 44 px to tap, whatever the size of the track. Name it with aria-labelledby (and aria-describedby). -->
    <button
        type="button"
        role="switch"
        class="flex h-11 w-[52px] shrink-0 items-center justify-center rounded-ui disabled:cursor-not-allowed disabled:opacity-45 pointer-coarse:w-14"
        :aria-checked="modelValue ? 'true' : 'false'"
        @click="emit('update:modelValue', !modelValue)"
    >
        <span class="relative block h-6 w-[42px] rounded-full transition-colors pointer-coarse:h-7 pointer-coarse:w-[46px]" :class="modelValue ? 'bg-accent' : 'bg-control'">
            <span
                class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white shadow-[0_1px_2px_rgb(0_0_0/0.25)] transition-transform motion-reduce:transition-none pointer-coarse:size-6"
                :class="modelValue ? 'translate-x-[18px]' : ''"
            ></span>
        </span>
    </button>
</template>

<script setup>
/** An on/off switch for a boolean setting; the change applies to the form, like a checkbox. */
defineProps({ modelValue: { type: Boolean, default: false } });
const emit = defineEmits(['update:modelValue']);
</script>
