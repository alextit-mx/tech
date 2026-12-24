<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';

defineProps<{ title: string; description?: string; icon?: LucideIcon }>();
</script>

<template>
    <div class="portal-empty">
        <component :is="icon" v-if="icon" :size="22" aria-hidden="true" />
        <p class="font-semibold">{{ title }}</p>
        <p v-if="description" class="text-muted-foreground">
            {{ description }}
        </p>
        <div v-if="$slots.default" class="mt-2"><slot /></div>
    </div>
</template>
