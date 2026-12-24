<script setup lang="ts">
import type { AlertTone } from '@/portal/alert';

defineProps<{ tone: AlertTone }>();
</script>

<template>
    <svg
        class="portal-alert-icon"
        :data-tone="tone"
        viewBox="0 0 64 64"
        fill="none"
        stroke="currentColor"
        stroke-width="3.2"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <circle cx="32" cy="32" r="29" class="portal-alert-ring" />
        <path
            v-if="tone === 'success'"
            class="portal-alert-check"
            pathLength="1"
            d="m19 33 8 8 18-19"
        />
        <path v-else-if="tone === 'error'" d="m23 23 18 18m0-18L23 41" />
        <path
            v-else-if="tone === 'warning'"
            d="M32 20v15m0 8h.01"
            stroke-width="4"
        />
        <path
            v-else
            d="M23 41a7 7 0 0 1-1-14 10 10 0 0 1 19 1 6.5 6.5 0 0 1-1 13H23Z"
        />
    </svg>
</template>
