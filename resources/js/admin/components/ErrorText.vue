<template>
    <p v-if="message" class="text-[13px] font-normal text-danger">{{ message }}</p>
</template>

<script setup>
defineProps({ message: { type: String, default: null } });
</script>
