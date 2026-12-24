<script setup lang="ts">
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <header class="portal-page-heading">
        <div>
            <h1>{{ title }}</h1>
            <p v-if="description">{{ description }}</p>
            <slot name="meta" />
        </div>
        <div v-if="$slots.actions" class="portal-page-actions">
            <slot name="actions" />
        </div>
    </header>
</template>
