<script setup lang="ts">
defineProps<{ label: string }>();
</script>

<template>
    <div class="portal-surface portal-filters" role="group" :aria-label="label">
        <div class="portal-filter-fields"><slot /></div>
        <div v-if="$slots.chips" class="portal-chips">
            <slot name="chips" />
        </div>
    </div>
</template>
