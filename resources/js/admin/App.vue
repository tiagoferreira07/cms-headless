<template>
    <RouterView />
    <div
        v-if="session.notice"
        role="status"
        class="fixed right-4 bottom-4 z-50 max-w-sm rounded-ui border px-4 py-3 text-sm shadow-lg"
        :class="session.notice.kind === 'error' ? 'border-danger bg-surface text-danger' : 'border-ink bg-ink text-on-ink'"
    >
        {{ session.notice.message }}
    </div>
</template>

<script setup>
import { session } from './session';
</script>
