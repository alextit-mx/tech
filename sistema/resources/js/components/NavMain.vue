<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { usePortalNavigation } from '@/composables/usePortalNavigation';
import type { PortalDestination } from '@/composables/usePortalNavigation';

defineProps<{ items: PortalDestination[]; label?: string }>();

const { active } = usePortalNavigation();
const { setOpenMobile } = useSidebar();
</script>

<template>
    <SidebarGroup class="portal-nav-group">
        <SidebarGroupLabel v-if="label">{{ label }}</SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.href">
                <SidebarMenuButton
                    as-child
                    :is-active="active?.href === item.href"
                    :tooltip="item.title"
                >
                    <Link
                        :href="item.href"
                        :aria-current="
                            active?.href === item.href ? 'page' : undefined
                        "
                        :aria-label="
                            item.count != null
                                ? `${item.title}, ${item.count}`
                                : item.title
                        "
                        @click="setOpenMobile(false)"
                    >
                        <component :is="item.icon" aria-hidden="true" />
                        <span>{{ item.title }}</span>
                        <span
                            v-if="item.count != null"
                            class="portal-nav-count"
                            >{{ item.count }}</span
                        >
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
