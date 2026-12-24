<script setup lang="ts">
import { computed } from 'vue';
import { CloudUpload, LoaderCircle, WifiOff } from '@lucide/vue';
import {
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import { Button } from '@/components/ui/button';
import { usePortalConnection } from '@/composables/usePortalConnection';
import { portalPreparation } from '@/composables/useOfflinePortal';

const {
    cached,
    status,
    offline,
    groups,
    pending,
    uploading,
    upload,
    printerStatus,
    refreshAgent,
} = usePortalConnection();
const label = computed(() =>
    offline.value
        ? pending.value
            ? `Sin internet · ${pending.value} por subir`
            : 'Sin internet'
        : uploading.value
          ? `Subiendo ${uploading.value}…`
          : status.value === 'restored'
            ? 'De nuevo en línea'
            : 'En línea',
);
const copy = computed(() => {
    const snapshot = portalPreparation.value;
    if (snapshot.state === 'no disponible')
        return `No disponible · ${snapshot.reason}`;
    if (snapshot.state === 'preparando') return 'Preparando…';
    const date = new Date(snapshot.savedAt);
    return `Lista · copia del ${date.toLocaleDateString('es-MX', { day: '2-digit', month: '2-digit', year: 'numeric' })} a las ${date.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' })}`;
});
</script>

<template>
    <PopoverRoot
        @update:open="
            (open) => {
                if (open) void refreshAgent();
            }
        "
    >
        <PopoverTrigger
            class="portal-connection-trigger"
            :data-state-label="
                offline ? 'offline' : uploading ? 'uploading' : status
            "
            :aria-label="'Estado de conexión: ' + label"
            :title="label"
        >
            <span class="portal-connection-label" aria-hidden="true">
                <WifiOff v-if="offline" class="size-3.5 shrink-0" />
                <LoaderCircle
                    v-else-if="uploading"
                    class="portal-connection-spinner size-3.5 shrink-0"
                />
                <i v-else class="portal-connection-dot" />
                <template v-if="label !== 'En línea'">{{ label }}</template>
            </span>
        </PopoverTrigger>
        <span class="sr-only" role="status">{{ label }}</span>
        <PopoverPortal>
            <PopoverContent
                class="portal-layer portal-connection-panel"
                align="end"
                :side-offset="7"
                :collision-padding="12"
                aria-label="Conexión y pendientes"
            >
                <h2>Conexión y pendientes</h2>
                <dl>
                    <div>
                        <dt>Conexión</dt>
                        <dd>{{ offline ? 'Sin internet' : 'En línea' }}</dd>
                    </div>
                    <div>
                        <dt>Copia para trabajar sin internet</dt>
                        <dd>{{ copy }}</dd>
                        <dd v-if="cached && offline">
                            Abierto sin internet con la información guardada.
                        </dd>
                    </div>
                    <div>
                        <dt>Agente de impresión</dt>
                        <dd>{{ printerStatus }}</dd>
                    </div>
                </dl>
                <div class="portal-connection-outbox">
                    <h3>Pendientes por subir</h3>
                    <ul v-if="groups.length" class="space-y-2">
                        <li v-for="group in groups" :key="group.label">
                            <div class="flex justify-between gap-3">
                                <span>{{ group.label }}</span
                                ><strong>{{ group.count() }}</strong>
                            </div>
                            <p
                                v-if="group.issue?.()"
                                class="text-sm text-destructive"
                            >
                                {{ group.issue?.() }}
                            </p>
                            <p
                                v-for="error in group.errors?.()"
                                :key="error.id"
                                class="text-sm text-destructive"
                            >
                                {{ error.label }}: {{ error.text }}
                            </p>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        Sin pendientes.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        class="mt-3 w-full"
                        :disabled="offline || !!uploading || !pending"
                        @click="upload"
                    >
                        <CloudUpload class="size-4" aria-hidden="true" />
                        Subir ahora
                    </Button>
                </div>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
