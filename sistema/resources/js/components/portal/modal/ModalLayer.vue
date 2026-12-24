<script setup lang="ts">
import { LoaderCircle, X } from '@lucide/vue';
import {
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { onMounted, provide, ref, shallowRef, useId, watch } from 'vue';
import { modalContext } from '@/composables/useModal';
import type { ModalEntry } from '@/composables/useModal';
import AlertIcon from './AlertIcon.vue';

const props = defineProps<{
    entry: ModalEntry;
    index: number;
    active: boolean;
}>();
const emit = defineEmits<{ dismiss: []; left: [] }>();
const footer = useId();
provide(modalContext, { entry: props.entry, footer });
const visible = ref(false);
const mounted = ref(false);
const loading = ref(!!props.entry.load);
const failure = ref('');
const data = shallowRef(props.entry.props ?? {});
const heading = ref<HTMLElement>();
const toastTarget = ref<HTMLElement>();
watch(toastTarget, (target) => (props.entry.toastTarget = target));

async function load() {
    if (!props.entry.load) return;
    loading.value = true;
    failure.value = '';
    try {
        data.value = { ...props.entry.props, ...(await props.entry.load()) };
    } catch (error) {
        failure.value =
            error instanceof Error
                ? error.message
                : 'No se pudo cargar la información.';
    } finally {
        loading.value = false;
    }
}

onMounted(() => {
    visible.value = true;
    mounted.value = true;
    void load();
});

function dismiss(event: Event) {
    event.preventDefault();
    if (props.active) emit('dismiss');
}

function keyboard(event: KeyboardEvent) {
    if (
        !props.active ||
        event.key !== 'Enter' ||
        (!(event.ctrlKey || event.metaKey) &&
            (!props.entry.tone ||
                (event.target instanceof HTMLElement &&
                    !!event.target.closest(
                        'button, a, input, textarea, select',
                    ))))
    )
        return;
    event.preventDefault();
    event.stopPropagation();
    if (!props.entry.busy?.()) props.entry.submit?.();
}
</script>

<template>
    <DialogRoot :open="visible && !entry.closing">
        <DialogPortal>
            <Transition name="portal-modal" @after-leave="emit('left')">
                <div
                    v-if="visible && !entry.closing"
                    class="portal-modal-layer"
                    :data-size="entry.size ?? 'medium'"
                    :style="{
                        zIndex: 60 + index * 4,
                        '--modal-origin': entry.origin,
                    }"
                >
                    <DialogOverlay
                        force-mount
                        class="portal-modal-backdrop"
                        @pointerdown.stop="dismiss"
                    />
                    <DialogContent
                        force-mount
                        class="portal-layer portal-modal-card"
                        :data-active="active"
                        :data-tone="entry.tone"
                        @escape-key-down="dismiss"
                        @pointer-down-outside="dismiss"
                        @focus-outside.prevent
                        @open-auto-focus="
                            (event) => {
                                event.preventDefault();
                                heading?.focus({ preventScroll: true });
                            }
                        "
                        @close-auto-focus.prevent
                        @keydown="keyboard"
                    >
                        <header class="portal-modal-heading">
                            <div class="min-w-0">
                                <AlertIcon
                                    v-if="entry.tone"
                                    :tone="entry.tone"
                                />
                                <DialogTitle as-child>
                                    <h2 ref="heading" tabindex="-1">
                                        {{ entry.title }}
                                    </h2>
                                </DialogTitle>
                                <DialogDescription
                                    :class="{ 'sr-only': !entry.description }"
                                >
                                    {{ entry.description ?? entry.title }}
                                </DialogDescription>
                            </div>
                            <button
                                type="button"
                                class="portal-modal-close"
                                aria-label="Cerrar"
                                :disabled="entry.busy?.()"
                                @click="emit('dismiss')"
                            >
                                <X class="size-5" aria-hidden="true" />
                            </button>
                        </header>
                        <div class="portal-modal-body">
                            <p
                                v-if="loading"
                                role="status"
                                class="flex items-center gap-2"
                            >
                                <LoaderCircle
                                    class="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                                Cargando…
                            </p>
                            <div v-else-if="failure" class="space-y-3">
                                <p role="alert" class="text-destructive">
                                    {{ failure }}
                                </p>
                                <button
                                    type="button"
                                    class="portal-chip"
                                    @click="load"
                                >
                                    Reintentar
                                </button>
                            </div>
                            <component
                                :is="entry.component"
                                v-else-if="mounted"
                                v-bind="data"
                            />
                        </div>
                        <div :id="footer" class="portal-modal-footer" />
                        <div ref="toastTarget" />
                    </DialogContent>
                </div>
            </Transition>
        </DialogPortal>
    </DialogRoot>
</template>
