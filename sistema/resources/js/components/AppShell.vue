<script setup lang="ts">
import { useMediaQuery } from '@vueuse/core';
import { usePage } from '@inertiajs/vue3';
import { SidebarProvider } from '@/components/ui/sidebar';
import type { AppVariant } from '@/types';

type Props = {
    variant?: AppVariant;
};

withDefaults(defineProps<Props>(), {
    variant: 'sidebar',
});

const compact = useMediaQuery('(max-width: 1100px)');
const preference = document.cookie
    .split('; ')
    .find((cookie) => cookie.startsWith('sidebar_state='));
const isOpen = preference ? usePage().props.sidebarOpen : !compact.value;
</script>

<template>
    <div v-if="variant === 'header'" class="flex min-h-screen w-full flex-col">
        <slot />
    </div>
    <SidebarProvider v-else :default-open="isOpen" data-portal>
        <slot />
    </SidebarProvider>
</template>
