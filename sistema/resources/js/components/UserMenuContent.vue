<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { LogOut, Settings, Volume2 } from '@lucide/vue';
import { soundPreferences, updateSound } from '@/portal/sound';
import { clearInquiryData } from '@/inquiry/offline';
import { clearPosCaches } from '@/pos/serviceWorker';
import {
    DropdownMenuCheckboxItem,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import { logout } from '@/routes';
import { edit } from '@/routes/admin/profile';
import type { User } from '@/types';

type Props = {
    user: User;
};

const handleLogout = async () => {
    await clearInquiryData(props.user.id);
    await clearPosCaches();
    router.flushAll();
    router.post(logout.url());
};

const props = defineProps<Props>();
const volumes = [15, 35, 60, 85, 100];
</script>

<template>
    <DropdownMenuLabel class="p-0 font-normal">
        <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
            <UserInfo :user="user" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <DropdownMenuGroup>
        <DropdownMenuItem :as-child="true">
            <Link class="block w-full cursor-pointer" :href="edit()" prefetch>
                <Settings class="mr-2 h-4 w-4" />
                Tu cuenta
            </Link>
        </DropdownMenuItem>
        <DropdownMenuCheckboxItem
            :model-value="soundPreferences.enabled"
            @update:model-value="(enabled) => updateSound({ enabled })"
            @select.prevent
        >
            Sonido de avisos
        </DropdownMenuCheckboxItem>
        <DropdownMenuSub>
            <DropdownMenuSubTrigger>
                <Volume2 class="mr-2 size-4" aria-hidden="true" />
                Volumen · {{ soundPreferences.volume }} %
            </DropdownMenuSubTrigger>
            <DropdownMenuSubContent
                class="portal-layer"
                aria-label="Volumen de avisos"
            >
                <DropdownMenuRadioGroup
                    :model-value="String(soundPreferences.volume)"
                    @update:model-value="
                        (value) => updateSound({ volume: Number(value) })
                    "
                >
                    <DropdownMenuRadioItem
                        v-for="volume in volumes"
                        :key="volume"
                        :value="String(volume)"
                    >
                        {{ volume }} %
                    </DropdownMenuRadioItem>
                </DropdownMenuRadioGroup>
            </DropdownMenuSubContent>
        </DropdownMenuSub>
    </DropdownMenuGroup>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true">
        <button
            class="flex w-full cursor-pointer items-center"
            type="button"
            @click="handleLogout"
            data-test="logout-button"
        >
            <LogOut class="mr-2 h-4 w-4" />
            Cerrar sesión
        </button>
    </DropdownMenuItem>
</template>
