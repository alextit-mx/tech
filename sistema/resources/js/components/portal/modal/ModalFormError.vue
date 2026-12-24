<script setup lang="ts">
defineProps<{ message?: string }>();
</script>

<template>
    <p v-if="message" role="alert" class="portal-modal-error">{{ message }}</p>
</template>
