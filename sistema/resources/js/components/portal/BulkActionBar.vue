<script setup lang="ts">
defineProps<{ count: number }>();
</script>

<template>
    <Transition name="portal-rise">
        <div
            v-if="count"
            class="portal-surface portal-bulk-bar"
            role="group"
            aria-label="Acciones para productos seleccionados"
        >
            <strong aria-live="polite"
                >{{ count }}
                {{ count === 1 ? 'seleccionado' : 'seleccionados' }}</strong
            >
            <slot />
        </div>
    </Transition>
</template>
