<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ArrowUpRight, Search } from '@lucide/vue';
import { useEventListener } from '@vueuse/core';
import { computed, defineAsyncComponent, ref } from 'vue';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import ConnectionIndicator from '@/components/portal/ConnectionIndicator.vue';
import { SidebarTrigger, useSidebar } from '@/components/ui/sidebar';
import { useModal } from '@/composables/useModal';
import { usePortalNavigation } from '@/composables/usePortalNavigation';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{ breadcrumbs?: BreadcrumbItem[] }>();
const page = usePage();
const { home, active } = usePortalNavigation();
const { active: modalOpen } = useModal();
const { isMobile, openMobile, open: sidebarOpen } = useSidebar();
const breadcrumbs = computed(() => {
    if (props.breadcrumbs?.length) return props.breadcrumbs;
    if (!active.value) return [home, { title: 'Mi cuenta', href: page.url }];
    if (active.value.href === home.href) return [home];
    return [home, active.value];
});

const QuickSearch = defineAsyncComponent(
    () => import('@/components/portal/QuickSearch.vue'),
);
const searchLoaded = ref(false);
const searchOpen = ref(false);
const searchButton = ref<HTMLButtonElement>();
const apple = /Mac|iPad|iPhone/.test(navigator.platform);
const shortcut = apple ? '⌘ K' : 'Ctrl K';

function showSearch() {
    searchLoaded.value = true;
    searchOpen.value = true;
}
useEventListener('keydown', (event) => {
    if (
        modalOpen() ||
        !(event.ctrlKey || event.metaKey) ||
        event.key.toLowerCase() !== 'k'
    )
        return;
    event.preventDefault();
    if (searchOpen.value) {
        searchOpen.value = false;
    } else {
        showSearch();
    }
});
</script>

<template>
    <header class="portal-header">
        <div class="portal-header-location">
            <SidebarTrigger
                :aria-expanded="isMobile ? openMobile : sidebarOpen"
                aria-keyshortcuts="Control+B Meta+B"
                title="Alternar navegación (Ctrl+B / ⌘B)"
            />
            <Breadcrumbs :breadcrumbs="breadcrumbs" />
        </div>
        <div class="portal-header-tools">
            <button
                ref="searchButton"
                type="button"
                class="portal-search-trigger"
                aria-haspopup="dialog"
                aria-label="Búsqueda rápida"
                aria-keyshortcuts="Control+K Meta+K"
                title="Búsqueda rápida (Ctrl+K / ⌘K)"
                @click="showSearch"
            >
                <Search :size="17" aria-hidden="true" />
                <span>Buscar</span>
                <kbd>{{ shortcut }}</kbd>
            </button>
            <ConnectionIndicator />
            <AppearanceTabs compact />
            <a
                href="/"
                class="portal-public-link"
                aria-label="Ver sitio público"
                title="Ver sitio público"
            >
                <span>Sitio público</span
                ><ArrowUpRight :size="17" aria-hidden="true" />
            </a>
        </div>
        <QuickSearch
            v-if="searchLoaded"
            v-model:open="searchOpen"
            :trigger="searchButton"
        />
    </header>
</template>
