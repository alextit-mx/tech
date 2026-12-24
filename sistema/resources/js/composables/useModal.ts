import { router } from '@inertiajs/vue3';
import {
    computed,
    inject,
    nextTick,
    onMounted,
    onUnmounted,
    shallowReactive,
    shallowRef,
    watch,
} from 'vue';
import type { Component, InjectionKey } from 'vue';
import ConfirmModal from '@/components/portal/modal/ConfirmModal.vue';
import { playSound } from '@/portal/sound';
import type { AlertTone } from '@/portal/alert';

type Query = Record<string, string | number>;

export type ModalOptions = {
    title: string;
    description?: string;
    size?: 'small' | 'medium' | 'large' | 'full';
    component: Component;
    props?: Record<string, unknown>;
    query?: Query;
    load?: () => Promise<Record<string, unknown>>;
    onSaved?: (result: any) => void;
    onClosed?: () => void;
    tone?: AlertTone;
};

export type ModalEntry = ModalOptions & {
    id: number;
    trigger?: HTMLElement;
    origin: string;
    dirty?: () => boolean;
    busy?: () => boolean;
    submit?: () => void;
    discard?: boolean;
    closing?: boolean;
    toastTarget?: HTMLElement;
};

const modalKeys = [
    'nuevo',
    'editar',
    'ver',
    'borrar',
    'caja',
    'cliente',
    'customer_id',
    'fotos',
    'cotizar',
    'borrarFoto',
    'duplicar',
];
const stack = shallowRef<ModalEntry[]>([]);
const topEntry = computed(() =>
    [...stack.value].reverse().find((entry) => !entry.closing),
);
export const modalToastTarget = computed(() => topEntry.value?.toastTarget);
const current = shallowRef(new URL(window.location.href));
let sequence = 0;
let afterBack: (() => void) | undefined;
let allowBack = false;
let handleHistory: ((event: PopStateEvent) => void) | undefined;
// Los pasos de un modal se resuelven antes que el historial de páginas de Inertia.
window.addEventListener('popstate', (event) => handleHistory?.(event), true);

export const modalContext: InjectionKey<{
    entry: ModalEntry;
    footer: string;
}> = Symbol('portal modal');

function base(url: URL) {
    const result = new URL(url);
    for (const key of modalKeys) result.searchParams.delete(key);
    result.searchParams.sort();
    return result.href;
}

function setUrl(url: URL, push: boolean) {
    if (push) {
        window.history.pushState(
            { ...window.history.state, portalModalParent: current.value.href },
            '',
            url,
        );
    } else {
        const state = { ...window.history.state };
        delete state.portalModalParent;
        window.history.replaceState(state, '', url);
    }
    current.value = url;
}

function matches(query: Query, url: URL) {
    return Object.entries(query).every(
        ([key, value]) => url.searchParams.get(key) === String(value),
    );
}

function remove(entry: ModalEntry) {
    if (entry.closing) return;
    entry.closing = true;
    void nextTick(() => {
        if (entry.trigger?.isConnected) {
            entry.trigger.focus({ preventScroll: true });
        } else if (!topEntry.value) {
            document
                .getElementById('portal-main')
                ?.focus({ preventScroll: true });
        }
    });
    entry.onClosed?.();
}

function open(options: ModalOptions, event?: Event, fromUrl = false) {
    const trigger =
        event?.currentTarget instanceof HTMLElement
            ? event.currentTarget
            : document.activeElement instanceof HTMLElement
              ? document.activeElement
              : undefined;
    const rect = trigger?.getBoundingClientRect();
    const origin =
        rect && rect.width > 0 && trigger !== document.body
            ? `clamp(0px, calc(${rect.x + rect.width / 2}px - var(--modal-left)), 100%) clamp(0px, calc(${rect.y + rect.height / 2}px - var(--modal-top)), 100%)`
            : '50% 40%';
    const entry = shallowReactive<ModalEntry>({
        tone: options.component === ConfirmModal ? 'warning' : undefined,
        ...options,
        id: ++sequence,
        trigger,
        origin,
    });
    stack.value = [...stack.value, entry];
    if (options.component === ConfirmModal) playSound('warning');
    if (options.query && !fromUrl) {
        const url = new URL(current.value);
        for (const [key, value] of Object.entries(options.query))
            url.searchParams.set(key, String(value));
        if (url.href !== current.value.href) setUrl(url, true);
    }
    return entry;
}

function close(entry: ModalEntry, done?: () => void) {
    if (entry.closing) return;
    if (!entry.query) {
        remove(entry);
        done?.();
        return;
    }
    const url = new URL(current.value);
    for (const key of Object.keys(entry.query)) url.searchParams.delete(key);
    const parent = window.history.state?.portalModalParent as
        | string
        | undefined;
    if (
        parent &&
        base(new URL(parent)) === base(url) &&
        [...new URL(parent).searchParams].every(
            ([key, value]) => url.searchParams.get(key) === value,
        ) &&
        [...url.searchParams].length ===
            [...new URL(parent).searchParams].length
    ) {
        allowBack = true;
        afterBack = done;
        window.history.back();
        return;
    }
    setUrl(url, false);
    remove(entry);
    done?.();
}

function discard(action: () => void) {
    if (topEntry.value?.discard) return;
    const warning = open({
        title: '¿Descartar los cambios?',
        description: 'Los cambios de este formulario se perderán.',
        component: ConfirmModal,
        size: 'small',
        props: { label: 'Descartar cambios', danger: true },
        onSaved: action,
    });
    warning.discard = true;
}

function requestClose(entry: ModalEntry) {
    if (entry !== topEntry.value || entry.busy?.()) return;
    if (entry.dirty?.()) discard(() => close(entry));
    else close(entry);
}

export function useModal() {
    return {
        open,
        requestClose,
        active: () => !!topEntry.value,
        isTop: (entry: ModalEntry) => topEntry.value === entry,
    };
}

export function useModalEntry() {
    const context = inject(modalContext, null);
    return {
        ...context,
        complete: (result?: unknown) => {
            if (context)
                close(context.entry, () => context.entry.onSaved?.(result));
        },
    };
}

export function useModalRoute(
    resolve: (query: URLSearchParams) => ModalOptions | undefined,
) {
    const pathname = window.location.pathname;
    onMounted(() =>
        watch(
            current,
            (url) => {
                if (url.pathname !== pathname) return;
                const options = resolve(url.searchParams);
                const query = options?.query;
                if (
                    options &&
                    query &&
                    matches(query, url) &&
                    !stack.value.some(
                        (entry) =>
                            !entry.closing &&
                            entry.query &&
                            Object.entries(query).every(
                                ([key, value]) => entry.query?.[key] === value,
                            ),
                    )
                ) {
                    open(options, undefined, true);
                }
            },
            { immediate: true },
        ),
    );
}

export function useModalHost() {
    function pop(event: PopStateEvent) {
        const url = new URL(window.location.href);
        const previous = current.value;
        const linked = stack.value.some(
            (entry) => !entry.closing && entry.query,
        );
        const local =
            base(url) === base(previous) &&
            (linked || modalKeys.some((key) => url.searchParams.has(key)));
        const top = topEntry.value;

        if (
            top &&
            !allowBack &&
            (top.busy?.() || top.dirty?.() || top.discard)
        ) {
            event.stopImmediatePropagation();
            window.history.pushState(
                { ...window.history.state, portalModalParent: url.href },
                '',
                previous,
            );
            if (!top.busy?.() && !top.discard) {
                discard(() => {
                    allowBack = true;
                    window.history.back();
                });
            }
            return;
        }

        allowBack = false;
        if (local) event.stopImmediatePropagation();
        for (const entry of [...stack.value].reverse()) {
            if (!local || !entry.query || !matches(entry.query, url))
                remove(entry);
        }
        current.value = url;
        const callback = afterBack;
        afterBack = undefined;
        callback?.();
    }

    function unload(event: BeforeUnloadEvent) {
        if (stack.value.some((item) => item.dirty?.() || item.busy?.()))
            event.preventDefault();
    }

    let stopNavigate: (() => void) | undefined;
    let stopBefore: (() => void) | undefined;
    onMounted(() => {
        handleHistory = pop;
        window.addEventListener('beforeunload', unload);
        stopNavigate = router.on('navigate', () => {
            const url = new URL(window.location.href);
            // Las alertas (con tono) son avisos globales: la página nueva puede abrir una
            // al montarse, antes de este evento, y no deben cerrarse al navegar.
            if (base(url) !== base(current.value))
                for (const entry of [...stack.value].reverse())
                    if (!entry.tone) remove(entry);
            current.value = url;
        });
        stopBefore = router.on('before', (event) => {
            const top = topEntry.value;
            if (!top || event.detail.visit.async) return;
            if (top.busy?.()) return false;
            if (top.dirty?.()) {
                const { url } = event.detail.visit;
                discard(() => {
                    top.dirty = undefined;
                    router.visit(url);
                });
                return false;
            }
        });
    });
    onUnmounted(() => {
        handleHistory = undefined;
        window.removeEventListener('beforeunload', unload);
        stopNavigate?.();
        stopBefore?.();
        for (const entry of stack.value) remove(entry);
        stack.value = [];
    });
    return {
        stack,
        topEntry,
        requestClose,
        forget: (entry: ModalEntry) =>
            (stack.value = stack.value.filter((item) => item !== entry)),
    };
}
