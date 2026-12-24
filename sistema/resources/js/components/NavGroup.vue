<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import type { PortalGroup } from '@/composables/usePortalNavigation';

// Grupo plegable del menú. Con la barra angosta (solo íconos) se abre como menú flotante a la derecha.
const props = defineProps<{ group: PortalGroup; activeHref?: string | null }>();
const open = defineModel<boolean>('open', { default: false });
const { state, isMobile, setOpenMobile } = useSidebar();

const iconOnly = computed(() => state.value === 'collapsed' && !isMobile.value);
const hasActive = computed(() =>
    props.group.items.some((item) => item.href === props.activeHref),
);
const count = computed(() =>
    props.group.items.reduce((sum, item) => sum + (item.count ?? 0), 0),
);
</script>

<template>
    <SidebarMenuItem class="portal-nav-folder">
        <DropdownMenu v-if="iconOnly">
            <DropdownMenuTrigger as-child>
                <SidebarMenuButton
                    :is-active="hasActive"
                    :aria-label="group.label"
                    :title="group.label"
                >
                    <component :is="group.icon" aria-hidden="true" />
                    <span>{{ group.label }}</span>
                </SidebarMenuButton>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                side="right"
                align="start"
                :side-offset="10"
                class="portal-nav-flyout min-w-56"
            >
                <DropdownMenuLabel>{{ group.label }}</DropdownMenuLabel>
                <DropdownMenuItem
                    v-for="item in group.items"
                    :key="item.href"
                    as-child
                >
                    <Link
                        :href="item.href"
                        :data-active="item.href === activeHref || undefined"
                        :aria-current="
                            item.href === activeHref ? 'page' : undefined
                        "
                    >
                        <component :is="item.icon" aria-hidden="true" />
                        {{ item.title }}
                        <span
                            v-if="item.count != null"
                            class="portal-nav-count"
                            >{{ item.count }}</span
                        >
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>

        <Collapsible v-else v-model:open="open">
            <CollapsibleTrigger as-child>
                <SidebarMenuButton :data-has-active="hasActive || undefined">
                    <component :is="group.icon" aria-hidden="true" />
                    <span>{{ group.label }}</span>
                    <span v-if="count && !open" class="portal-nav-count">{{
                        count
                    }}</span>
                    <ChevronRight
                        class="portal-nav-chevron"
                        aria-hidden="true"
                    />
                </SidebarMenuButton>
            </CollapsibleTrigger>
            <CollapsibleContent class="portal-nav-folder-content">
                <SidebarMenuSub class="portal-nav-sub">
                    <SidebarMenuSubItem
                        v-for="item in group.items"
                        :key="item.href"
                    >
                        <SidebarMenuSubButton
                            as-child
                            :is-active="item.href === activeHref"
                        >
                            <Link
                                :href="item.href"
                                :aria-current="
                                    item.href === activeHref
                                        ? 'page'
                                        : undefined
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
                        </SidebarMenuSubButton>
                    </SidebarMenuSubItem>
                </SidebarMenuSub>
            </CollapsibleContent>
        </Collapsible>
    </SidebarMenuItem>
</template>
