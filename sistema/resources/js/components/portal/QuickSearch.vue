<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { CornerDownLeft, Boxes, Contact, FileText, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { usePortalNavigation } from '@/composables/usePortalNavigation';
import type { PortalDestination } from '@/composables/usePortalNavigation';
import { customers, quotes } from '@/routes/admin';
import { lookup } from '@/routes/admin/customers';
import { edit as editProduct } from '@/routes/admin/products';
import {
    edit as editQuote,
    products as searchProducts,
} from '@/routes/admin/quotes';
import type { LucideIcon } from '@lucide/vue';

type Result = PortalDestination & { detail?: string };
type ResultGroup = { label: string; items: Result[] };

const open = defineModel<boolean>('open', { required: true });
const props = defineProps<{ trigger?: HTMLButtonElement }>();
const page = usePage();
const { destinations, actions } = usePortalNavigation();
const input = ref<HTMLInputElement>();
const list = ref<HTMLElement>();
const query = ref('');
const active = ref(-1);
const remote = ref<ResultGroup[]>([]);
const loading = ref(false);
const failed = ref(false);
let returnFocus: HTMLElement | undefined;

const normalize = (value: string) =>
    value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
const term = computed(() => query.value.trim());
const groups = computed<ResultGroup[]>(() => {
    const normalizedTerm = normalize(term.value);
    const tokens = normalizedTerm.split(/\s+/);
    const matches = (item: Result) =>
        tokens.every((token) => normalize(item.title).includes(token));
    const hasExactMatch = (group: ResultGroup) =>
        group.items.some(
            (item) =>
                normalize(item.title) === normalizedTerm ||
                (item.detail && normalize(item.detail) === normalizedTerm),
        );
    return [
        { label: 'Acciones rápidas', items: actions.value.filter(matches) },
        { label: 'Secciones', items: destinations.value.filter(matches) },
        ...remote.value,
    ]
        .filter((group) => group.items.length)
        .sort(
            (first, second) =>
                Number(hasExactMatch(second)) - Number(hasExactMatch(first)),
        );
});
const results = computed(() => groups.value.flatMap((group) => group.items));

async function get<T>(
    url: string,
    signal: AbortSignal,
    headers: HeadersInit = {},
): Promise<T> {
    const response = await fetch(url, {
        signal,
        headers: { Accept: 'application/json', ...headers },
    });
    if (!response.ok) throw new Error();
    return (await response.json()) as T;
}

function resultGroup<T>(
    label: string,
    icon: LucideIcon,
    promise: Promise<T[]>,
    map: (row: T) => Omit<Result, 'icon'>,
) {
    return promise.then((rows) => ({
        label,
        items: rows.slice(0, 5).map((row) => ({ icon, ...map(row) })),
    }));
}

watch(
    open,
    (value) => {
        if (value)
            returnFocus =
                document.activeElement instanceof HTMLElement
                    ? document.activeElement
                    : undefined;
        else query.value = '';
    },
    { immediate: true },
);

watch([term, open], ([value, visible], _, onCleanup) => {
    active.value = -1;
    remote.value = [];
    failed.value = false;
    loading.value = visible && value.length >= 2;
    if (!loading.value) return;
    const controller = new AbortController();
    const timer = window.setTimeout(async () => {
        const signal = controller.signal;
        const search = { query: { q: value } };
        const responses = await Promise.allSettled([
            resultGroup(
                'Productos',
                Boxes,
                get<{ id: number; name: string; sku: string }[]>(
                    searchProducts.url(search),
                    signal,
                ),
                (row) => ({
                    title: row.name,
                    detail: row.sku,
                    href: editProduct.url(row.id),
                }),
            ),
            resultGroup(
                'Clientes',
                Contact,
                get<{ name: string; phone: string | null }[]>(
                    lookup.url(search),
                    signal,
                ),
                (row) => ({
                    title: row.name,
                    detail: row.phone ?? undefined,
                    href: customers.url({ query: { search: row.name } }),
                }),
            ),
            resultGroup(
                'Cotizaciones',
                FileText,
                get<{
                    props: {
                        quotes: {
                            data: {
                                id: number;
                                folio: string;
                                customer?: { name: string };
                            }[];
                        };
                    };
                }>(quotes.url({ query: { search: value } }), signal, {
                    Accept: 'text/html, application/xhtml+xml',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Inertia': 'true',
                    'X-Inertia-Version': page.version ?? '',
                    'X-Inertia-Partial-Component': 'admin/Quotes',
                    'X-Inertia-Partial-Data': 'quotes',
                }).then((response) => response.props.quotes.data),
                (row) => ({
                    title: row.folio,
                    detail: row.customer?.name,
                    href: editQuote.url(row.id),
                }),
            ),
        ]);
        if (signal.aborted) return;
        remote.value = responses.flatMap((response) =>
            response.status === 'fulfilled' ? [response.value] : [],
        );
        failed.value = responses.some(
            (response) => response.status === 'rejected',
        );
        loading.value = false;
    }, 200);
    onCleanup(() => {
        window.clearTimeout(timer);
        controller.abort();
    });
});

function restoreFocus(event: Event) {
    event.preventDefault();
    const target =
        returnFocus?.isConnected && returnFocus !== document.body
            ? returnFocus
            : props.trigger;
    target?.focus();
}

function onKeys(event: KeyboardEvent) {
    const links = list.value?.querySelectorAll<HTMLAnchorElement>('a');
    if (!links?.length) return;
    if (
        event.key === 'Enter' &&
        !(event.ctrlKey || event.metaKey || event.altKey || event.shiftKey)
    ) {
        event.preventDefault();
        links[active.value < 0 ? 0 : active.value]?.click();
    }
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        const offset = event.key === 'ArrowDown' ? 1 : -1;
        const index =
            active.value < 0
                ? offset === 1
                    ? 0
                    : links.length - 1
                : active.value + offset;
        active.value = (index + links.length) % links.length;
        links[active.value]?.scrollIntoView({ block: 'nearest' });
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="portal-layer portal-command"
            @open-auto-focus="
                (event) => {
                    event.preventDefault();
                    input?.focus();
                }
            "
            @close-auto-focus="restoreFocus"
        >
            <DialogTitle>Búsqueda rápida</DialogTitle>
            <DialogDescription class="sr-only" id="portal-command-help">
                Busca secciones, productos, clientes o cotizaciones. Usa las
                flechas para recorrer las opciones y Enter para abrir.
            </DialogDescription>
            <div class="portal-command-input">
                <Search :size="18" aria-hidden="true" />
                <input
                    ref="input"
                    v-model="query"
                    type="search"
                    name="portal-search"
                    role="combobox"
                    aria-label="Buscar en el portal"
                    aria-controls="portal-command-results"
                    :aria-expanded="results.length > 0"
                    :aria-activedescendant="
                        active < 0 ? undefined : `portal-result-${active}`
                    "
                    aria-autocomplete="list"
                    autocomplete="off"
                    spellcheck="false"
                    placeholder="Busca una sección, un nombre o un folio…"
                    @keydown="onKeys"
                />
            </div>
            <div ref="list" class="portal-command-results">
                <div
                    id="portal-command-results"
                    role="listbox"
                    aria-label="Resultados de búsqueda"
                >
                    <div
                        v-for="group in groups"
                        :key="group.label"
                        role="group"
                        :aria-label="group.label"
                    >
                        <p aria-hidden="true">{{ group.label }}</p>
                        <Link
                            v-for="item in group.items"
                            :id="`portal-result-${results.indexOf(item)}`"
                            :key="item.href + item.title"
                            :href="item.href"
                            role="option"
                            :aria-selected="active === results.indexOf(item)"
                            @click="open = false"
                        >
                            <component
                                :is="item.icon"
                                :size="17"
                                aria-hidden="true"
                            />
                            <span
                                >{{ item.title
                                }}<small v-if="item.detail">{{
                                    item.detail
                                }}</small></span
                            >
                            <CornerDownLeft :size="15" aria-hidden="true" />
                        </Link>
                    </div>
                </div>
                <div
                    v-if="loading"
                    class="portal-command-loading"
                    role="status"
                >
                    <span class="sr-only">Buscando registros…</span>
                    <div
                        v-for="n in 3"
                        :key="n"
                        class="portal-skeleton"
                        aria-hidden="true"
                    />
                </div>
                <p v-if="failed" class="portal-command-message" role="status">
                    Algunos resultados no se pudieron cargar. Intenta con otra
                    búsqueda.
                </p>
                <p
                    v-else-if="!loading && !groups.length"
                    class="portal-command-message"
                    role="status"
                >
                    Sin coincidencias. Prueba otro nombre, SKU o folio.
                </p>
                <p v-else-if="term && !loading" class="sr-only" role="status">
                    {{ results.length }}
                    {{ results.length === 1 ? 'resultado' : 'resultados' }}
                </p>
            </div>
            <footer class="portal-command-footer" aria-hidden="true">
                <span><kbd>↑</kbd> <kbd>↓</kbd> Recorrer</span>
                <span><kbd>Enter</kbd> Abrir</span>
                <span><kbd>Esc</kbd> Cerrar</span>
            </footer>
        </DialogContent>
    </Dialog>
</template>
