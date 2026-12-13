<template>
    <main class="flex min-h-screen items-center justify-center p-6">
        <div class="card flex w-full max-w-sm flex-col gap-5 p-7">
            <div class="flex flex-col gap-1">
                <span class="font-mono text-xs text-muted">CMS</span>
                <h1 class="text-2xl font-semibold tracking-tight">{{ title }}</h1>
                <p v-if="$slots.lead" class="mt-1 text-[13px] text-muted"><slot name="lead" /></p>
            </div>
            <slot />
        </div>
    </main>
</template>

<script setup>
/** The small centred card of the screens used without a session: sign in, forgotten and new password. */
defineProps({ title: { type: String, required: true } });
</script>
