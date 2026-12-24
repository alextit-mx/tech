<script setup lang="ts">
import { onBeforeUnmount, onMounted, provide } from 'vue';
import {
    createPortalConnection,
    portalConnectionKey,
} from '@/composables/usePortalConnection';
import { provideOfflinePos } from '@/composables/useOfflinePos';
import { initializeSound } from '@/portal/sound';
import { modalToastTarget } from '@/composables/useModal';
import { usePage } from '@inertiajs/vue3';
import { useOfflinePortal } from '@/composables/useOfflinePortal';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import ModalHost from '@/components/portal/modal/ModalHost.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem } from '@/types';

const page = usePage();
const connection = createPortalConnection();
provide(portalConnectionKey, connection);
if (page.props.auth.canSell) provideOfflinePos(connection);
useOfflinePortal(connection);
let stopSound: (() => void) | undefined;
onMounted(() => {
    stopSound = initializeSound(page.props.auth.user.id);
});
onBeforeUnmount(() => stopSound?.());

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppShell variant="sidebar">
        <a href="#portal-main" class="portal-skip">Saltar al contenido</a>
        <AppSidebar />
        <AppContent
            id="portal-main"
            tabindex="-1"
            variant="sidebar"
            class="portal-content min-w-0"
        >
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <Transition name="portal-page">
                <div :key="page.component" class="portal-page">
                    <slot />
                </div>
            </Transition>
        </AppContent>
        <ModalHost />
        <!-- Cada aviso fija su esquina en portal/notify.ts; así no se borran al abrir
             o cerrar un modal (vue-sonner desmonta los que dependen de `position`). -->
        <Teleport :to="modalToastTarget ?? 'body'">
            <Toaster
                :position="modalToastTarget ? 'bottom-left' : 'bottom-right'"
                :offset="
                    modalToastTarget
                        ? { bottom: '5.5rem', left: '1rem' }
                        : undefined
                "
            />
        </Teleport>
    </AppShell>
</template>
