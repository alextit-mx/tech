<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { useModal, useModalEntry } from '@/composables/useModal';

withDefaults(
    defineProps<{
        label?: string;
        processing?: boolean;
        disabled?: boolean;
        danger?: boolean;
    }>(),
    { label: 'Guardar' },
);
const emit = defineEmits<{ submit: [] }>();
const { entry, footer } = useModalEntry();
const { requestClose } = useModal();
</script>

<template>
    <Teleport v-if="footer && entry" :to="'#' + footer" defer>
        <div v-if="$slots.context" class="portal-modal-context">
            <slot name="context" />
        </div>
        <div class="portal-modal-buttons">
            <Button
                type="button"
                variant="outline"
                :disabled="processing"
                @click="requestClose(entry)"
            >
                Cancelar
            </Button>
            <slot />
            <Button
                type="button"
                :variant="danger ? 'destructive' : 'default'"
                :class="{ 'portal-primary': !danger }"
                :disabled="processing || disabled"
                :aria-busy="processing"
                aria-keyshortcuts="Control+Enter Meta+Enter"
                @click="emit('submit')"
            >
                <LoaderCircle
                    v-if="processing"
                    class="size-4 animate-spin"
                    aria-hidden="true"
                />
                {{ processing ? 'Guardando…' : label }}
            </Button>
        </div>
    </Teleport>
</template>
