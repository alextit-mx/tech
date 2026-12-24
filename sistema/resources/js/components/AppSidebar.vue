<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavGroup from '@/components/NavGroup.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { usePortalNavigation } from '@/composables/usePortalNavigation';

const { home, shortcuts, groups, active, activeGroup } = usePortalNavigation();
const { setOpenMobile } = useSidebar();

// Acordeón: un grupo abierto a la vez; al navegar se abre el de la página actual.
const openGroup = ref<string | null>(activeGroup.value);
watch(activeGroup, (label) => {
    if (label) openGroup.value = label;
});
function toggle(label: string, value: boolean) {
    if (value) openGroup.value = label;
    else if (openGroup.value === label) openGroup.value = null;
}
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link
                            :href="home.href"
                            aria-label="Tech Computer, inicio"
                            @click="setOpenMobile(false)"
                        >
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>
        <SidebarContent>
            <nav aria-label="Navegación principal" class="portal-nav">
                <NavMain :items="shortcuts" />
                <SidebarGroup class="portal-nav-group">
                    <SidebarMenu>
                        <NavGroup
                            v-for="group in groups"
                            :key="group.label"
                            :group="group"
                            :active-href="active?.href"
                            :open="openGroup === group.label"
                            @update:open="toggle(group.label, $event)"
                        />
                    </SidebarMenu>
                </SidebarGroup>
            </nav>
        </SidebarContent>
        <SidebarFooter><NavUser /></SidebarFooter>
    </Sidebar>
</template>
