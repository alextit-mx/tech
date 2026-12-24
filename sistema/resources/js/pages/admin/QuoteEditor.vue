<script setup lang="ts">
import { pos, quotes as quoteIndex } from '@/routes/admin';
import {
    duplicate as duplicateQuote,
    edit as editQuote,
    pdf,
    status as quoteStatus,
    store,
    update,
} from '@/routes/admin/quotes';
import PageHeader from '@/components/portal/PageHeader.vue';
import { create as createWarranty } from '@/routes/admin/warranties';
import {
    ArrowDown,
    ArrowLeft,
    ArrowUp,
    FileText,
    LoaderCircle,
    MoreHorizontal,
    Plus,
    Search,
    Trash2,
} from '@lucide/vue';
import EmptyState from '@/components/portal/EmptyState.vue';
import ModalActions from '@/components/portal/modal/ModalActions.vue';
import ModalFormError from '@/components/portal/modal/ModalFormError.vue';
import ConfirmModal from '@/components/portal/modal/ConfirmModal.vue';
import { useModal, useModalEntry, useModalRoute } from '@/composables/useModal';
import type { ModalOptions } from '@/composables/useModal';
import { useModalForm } from '@/composables/useModalForm';
import { firstError, http } from '@/lib/http';
import { notify } from '@/portal/notify';
import InputError from '@/components/InputError.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    disableLeavingRow,
    useEditableRows,
} from '@/composables/useEditableRows';

import { annex as quotePdfAnnex } from '@/routes/admin/quotes/pdf';
import { show as showSale } from '@/routes/admin/sales';
import { Textarea } from '@/components/ui/textarea';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { products as searchQuoteProducts } from '@/actions/App/Http/Controllers/Admin/QuoteController';
import SearchHighlight from '@/components/SearchHighlight.vue';
import CustomerPicker from '@/components/CustomerPicker.vue';
import type { PickedCustomer, SatCatalogs } from '@/lib/customers';

interface Line {
    product_id: number | null;
    sku: string | null;
    description: string;
    brand: string | null;
    model: string | null;
    warranty: string | null;
    quantity: number;
    unit_price: number | string | null;
    unit_cost?: number | string | null;
    stock?: number;
    stock_24h?: number;
    image?: string;
    name?: string;
    /** Fecha desde la que no viene en la lista del proveedor (oculto en la tienda). */
    missing_since?: string | null;
}

const props = defineProps<{
    quote: any;
    customer: PickedCustomer | null;
    defaults: { valid_until: string };
    statuses: Record<string, string>;
    sources: Record<string, string>;
    links: { public: string; whatsapp: string | null } | null;
    margin: number | null;
    sat: SatCatalogs;
    onStatus?: (id: number) => void;
}>();

const page = usePage();
const isOwner = computed(() => page.props.auth.user.role === 'owner');

const { entry } = useModalEntry();
if (entry && props.quote) entry.title = props.quote.folio;
/* Normalmente es una página completa; el modal queda solo por compatibilidad. */
const inModal = !!entry;
const { open } = useModal();
const { form, message, send, controls, complete } = useModalForm({
    customer_id: props.customer?.id ?? null,
    status: props.quote?.status ?? 'draft',
    valid_until: (props.quote?.valid_until ?? props.defaults.valid_until).slice(
        0,
        10,
    ),
    discount: Number(props.quote?.discount ?? 0),
    build_name: props.quote?.build_name ?? '',
    notes: props.quote?.notes ?? '',
    internal_notes: props.quote?.internal_notes ?? '',
    items: (props.quote?.items ?? []).map((i: any) => ({
        product_id: i.product_id,
        sku: i.sku,
        brand: i.brand ?? '',
        model: i.model ?? '',
        warranty: i.warranty ?? '',
        description: i.description,
        quantity: i.quantity,
        unit_price: i.unit_price,
        unit_cost: i.unit_cost,
    })) as Line[],
});

const {
    key: lineKey,
    remove: removeLine,
    clearUndo,
} = useEditableRows(() => form.items);
const fields = {
    brand: 'Marca',
    model: 'Modelo',
    warranty: 'Garantía',
} as const;
type LineField = keyof Line;
const lineError = (index: number, field: LineField) =>
    form.errors[`items.${index}.${field}` as keyof typeof form.errors];

const money = (n: number) =>
    '$' +
    n.toLocaleString('es-MX', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
const lineTotal = (l: Line) =>
    l.unit_price === null || l.unit_price === ''
        ? null
        : Number(l.unit_price) * l.quantity;
const total = computed(() =>
    Math.max(
        0,
        form.items.reduce((s, l) => s + (lineTotal(l) ?? 0), 0) -
            Number(form.discount || 0),
    ),
);
const pending = computed(() => form.items.some((l) => lineTotal(l) === null));

/* ---------------- Cliente ---------------- */
const customer = ref<PickedCustomer | null>(props.customer);
watch(customer, (value) => {
    form.customer_id = value?.id ?? null;
});

/* ---------------- Productos ---------------- */
const productQuery = ref('');
const productResults = ref<Line[]>([]);
const searching = ref(false);
const searchError = ref(false);
const searched = ref(false);
const activeProduct = ref(-1);
let productTimer: number | undefined;
let productAbort: AbortController | undefined;

function closeProducts() {
    window.clearTimeout(productTimer);
    productAbort?.abort();
    productResults.value = [];
    searching.value = false;
    searched.value = false;
    activeProduct.value = -1;
}
function searchProducts() {
    closeProducts();
    searchError.value = false;
    const term = productQuery.value.trim();
    if (term.length < 2) return;
    searching.value = true;
    const controller = new AbortController();
    productAbort = controller;
    productTimer = window.setTimeout(async () => {
        try {
            const res = await fetch(
                searchQuoteProducts.url({ query: { q: term } }),
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            );
            if (!res.ok) throw new Error('search');
            const results = await res.json();
            if (controller.signal.aborted) return;
            productResults.value = results;
            activeProduct.value = results.length ? 0 : -1;
            searched.value = true;
        } catch {
            if (!controller.signal.aborted) searchError.value = true;
        } finally {
            if (!controller.signal.aborted) searching.value = false;
        }
    }, 220);
}
function productKey(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        closeProducts();
        return;
    }
    if (!productResults.value.length) return;
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        const direction = event.key === 'ArrowDown' ? 1 : -1;
        activeProduct.value =
            (activeProduct.value + direction + productResults.value.length) %
            productResults.value.length;
        document
            .getElementById(`quote-product-${activeProduct.value}`)
            ?.scrollIntoView({ block: 'nearest' });
    } else if (event.key === 'Enter' && activeProduct.value >= 0) {
        event.preventDefault();
        addProduct(productResults.value[activeProduct.value]);
    }
}
onBeforeUnmount(closeProducts);
function addProduct(p: Line) {
    const existing = form.items.find(
        (l) => l.product_id && l.product_id === p.product_id,
    );
    if (existing) existing.quantity++;
    else form.items.push({ ...p, quantity: 1 });
    productQuery.value = '';
    closeProducts();
}
async function addFree() {
    form.items.push({
        product_id: null,
        sku: null,
        brand: '',
        model: '',
        warranty: '',
        description: '',
        quantity: 1,
        unit_price: null,
    });
    await nextTick();
    document
        .getElementById(`quote-line-${lineKey(form.items.at(-1)!)}`)
        ?.focus();
}
function move(i: number, dir: number) {
    const j = i + dir;
    if (j < 0 || j >= form.items.length) return;
    const [line] = form.items.splice(i, 1);
    form.items.splice(j, 0, line);
    void nextTick(() => {
        const command = document.getElementById(
            `quote-move-${lineKey(line)}-${dir}`,
        ) as HTMLButtonElement | null;
        const description = document.getElementById(
            `quote-line-${lineKey(line)}`,
        );
        (command && !command.disabled ? command : description)?.focus({
            preventScroll: true,
        });
    });
}

/* ---------------- Guardar y acciones ---------------- */
function save() {
    const values = form.data();
    void send(
        props.quote ? 'PUT' : 'POST',
        props.quote ? update.url(props.quote.id) : store.url(),
        {
            ...values,
            items: values.items.map((line) => ({
                ...line,
                unit_price: line.unit_price === '' ? null : line.unit_price,
            })),
        },
        (result: { id: number; folio?: string }) => {
            clearUndo();
            if (inModal) {
                complete(result);
                return;
            }
            if (props.quote) {
                notify.success('Cotización guardada.');
                router.reload({ only: ['quote', 'links', 'margin'] });
                return;
            }
            notify.success(`Cotización ${result.folio ?? ''} creada.`);
            router.visit(editQuote.url(result.id), { replace: true });
        },
    );
}
controls(save);

/* En página: avisar antes de salir con cambios sin guardar. */
function warnUnload(event: BeforeUnloadEvent) {
    if (form.isDirty && !form.processing) event.preventDefault();
}
let removeLeaveGuard: (() => void) | undefined;
onMounted(() => {
    if (inModal) return;
    removeLeaveGuard = router.on('before', (event) => {
        const visit = event.detail.visit;
        if (!form.isDirty || form.processing || visit.method !== 'get') return true;
        if (visit.url.pathname === window.location.pathname) return true;
        return window.confirm(
            'Tienes cambios sin guardar en la cotización. ¿Salir sin guardar?',
        );
    });
    window.addEventListener('beforeunload', warnUnload);
});
onBeforeUnmount(() => {
    removeLeaveGuard?.();
    window.removeEventListener('beforeunload', warnUnload);
});
function saveShortcut(event: KeyboardEvent) {
    if (inModal || !(event.ctrlKey || event.metaKey) || event.key !== 'Enter') return;
    event.preventDefault();
    save();
}

async function setStatus(status: string) {
    const result = await http('PATCH', quoteStatus.url(props.quote.id), {
        status,
    });
    if (!result.ok || !result.data) {
        notify.error(firstError(result.data));
        return;
    }
    form.status = status;
    form.defaults('status', status);
    props.onStatus?.(props.quote.id);
}
function duplicateOptions(): ModalOptions {
    return {
        title: '¿Duplicar la cotización guardada?',
        description: form.isDirty
            ? 'La copia se hará con los datos guardados. Los cambios de este formulario se perderán.'
            : 'Se creará una cotización nueva con el mismo cliente y las mismas partidas.',
        component: ConfirmModal,
        size: 'small',
        query: { duplicar: props.quote.id },
        props: {
            label: 'Duplicar cotización',
            action: () => http('POST', duplicateQuote.url(props.quote.id)),
        },
        onSaved: inModal
            ? complete
            : (result) => {
                  form.defaults();
                  form.reset();
                  router.visit(editQuote.url((result as { id: number }).id));
              },
    };
}
useModalRoute((query) =>
    props.quote && query.get('duplicar') === String(props.quote.id)
        ? duplicateOptions()
        : undefined,
);
function duplicate(event: Event) {
    open(duplicateOptions(), event);
}
</script>

<template>
    <Head v-if="!inModal" :title="quote ? quote.folio : 'Nueva cotización'" />
    <section
        class="portal-pilot portal-quote-editor"
        :class="{ 'portal-quote-page': !inModal }"
        @keydown="saveShortcut"
    >
        <div v-if="!inModal" class="portal-quote-page-head">
            <Link :href="quoteIndex.url()" class="portal-quote-back">
                <ArrowLeft :size="16" aria-hidden="true" /> Cotizaciones
            </Link>
            <PageHeader
                :title="quote ? `Cotización ${quote.folio}` : 'Nueva cotización'"
                :description="
                    quote
                        ? `${statuses[quote.status] ?? quote.status} · vigente hasta ${new Date(form.valid_until + 'T12:00:00').toLocaleDateString('es-MX', { day: 'numeric', month: 'long' })}`
                        : 'Elige al cliente, agrega productos y guarda para compartirla.'
                "
            />
        </div>
        <header
            v-if="quote"
            class="mb-4 flex flex-wrap items-center justify-between gap-3"
        >
            <p class="text-sm text-muted-foreground">
                {{ sources[quote.source] }} ·
                {{ quote.user?.name ?? 'Sin vendedor' }} ·
                {{ new Date(quote.created_at).toLocaleString('es-MX') }}
            </p>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="page.props.auth.canSell"
                    variant="outline"
                    as-child
                >
                    <Link :href="pos.url({ query: { quote: quote.id } })"
                        >Convertir en venta</Link
                    >
                </Button>
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button variant="outline"
                            ><MoreHorizontal aria-hidden="true" /> Compartir y
                            más</Button
                        >
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        class="portal-layer min-w-52"
                        align="end"
                    >
                        <DropdownMenuItem v-if="links?.whatsapp" as-child>
                            <a
                                :href="links.whatsapp"
                                target="_blank"
                                rel="noopener"
                                @click="
                                    quote.status === 'draft' &&
                                    setStatus('sent')
                                "
                                >Enviar por WhatsApp</a
                            >
                        </DropdownMenuItem>
                        <DropdownMenuItem as-child
                            ><a
                                :href="pdf.url(quote.id)"
                                target="_blank"
                                rel="noopener"
                                >Ver PDF</a
                            ></DropdownMenuItem
                        >
                        <DropdownMenuItem as-child
                            ><a
                                :href="quotePdfAnnex.url(quote.id)"
                                target="_blank"
                                rel="noopener"
                                >Cotización + anexos</a
                            ></DropdownMenuItem
                        >
                        <DropdownMenuItem v-if="links?.public" as-child
                            ><a
                                :href="links.public"
                                target="_blank"
                                rel="noopener"
                                >Ver como cliente</a
                            ></DropdownMenuItem
                        >
                        <DropdownMenuSeparator />
                        <DropdownMenuItem @select="duplicate"
                            >Duplicar cotización</DropdownMenuItem
                        >
                        <DropdownMenuItem
                            v-if="quote.status === 'accepted'"
                            as-child
                        >
                            <Link
                                :href="
                                    createWarranty.url({
                                        query: { quote: quote.id },
                                    })
                                "
                                >Emitir garantía</Link
                            >
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>
        <div
            v-if="quote?.sales?.length"
            class="flex flex-wrap gap-2"
            aria-label="Ventas de esta cotización"
        >
            <Link
                v-for="sale in quote.sales"
                :key="sale.id"
                :href="showSale.url(sale.id)"
                class="portal-chip"
                >Vendida · {{ sale.folio }}</Link
            >
        </div>

        <div class="portal-workbench portal-quote-workbench">
            <div class="grid content-start gap-4">
                <!-- Cliente -->
                <div
                    class="portal-surface p-4"
                    tabindex="-1"
                    :data-quote-error="
                        form.errors.customer_id ? 'true' : undefined
                    "
                >
                    <h2 class="mb-3 font-semibold">Cliente</h2>
                    <CustomerPicker
                        v-model="customer"
                        :sat="sat"
                        :error="form.errors.customer_id"
                    />
                </div>

                <!-- Partidas -->
                <div class="rounded-xl border">
                    <div class="portal-panel-heading">
                        <h2>
                            Partidas
                            <span
                                class="ml-1 text-sm font-normal text-muted-foreground"
                                >{{ form.items.length }}</span
                            >
                        </h2>
                        <Button type="button" variant="outline" @click="addFree"
                            ><Plus aria-hidden="true" />Partida libre</Button
                        >
                    </div>
                    <div class="portal-line-search">
                        <div class="relative w-full">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input
                                aria-label="Agregar producto"
                                role="combobox"
                                aria-autocomplete="list"
                                aria-controls="quote-product-results"
                                :aria-expanded="productResults.length > 0"
                                :aria-activedescendant="
                                    activeProduct >= 0
                                        ? `quote-product-${activeProduct}`
                                        : undefined
                                "
                                @keydown="productKey"
                                @blur="closeProducts"
                                v-model="productQuery"
                                placeholder="Nombre, SKU, modelo o marca…"
                                name="product_search"
                                autocomplete="off"
                                class="w-full pl-9"
                                @input="searchProducts"
                            />
                            <div
                                v-if="searching || searched || searchError"
                                class="portal-search-results"
                            >
                                <div
                                    v-if="searching"
                                    class="portal-command-loading p-2"
                                    role="status"
                                >
                                    <span class="sr-only"
                                        >Buscando productos…</span
                                    >
                                    <div
                                        v-for="n in 2"
                                        :key="n"
                                        class="portal-skeleton"
                                        aria-hidden="true"
                                    />
                                </div>
                                <p
                                    v-else-if="searchError"
                                    role="alert"
                                    class="p-4 text-sm text-destructive"
                                >
                                    No se pudo buscar. Intenta de nuevo.
                                </p>
                                <p
                                    v-else-if="!productResults.length"
                                    role="status"
                                    class="p-4 text-sm text-muted-foreground"
                                >
                                    Sin resultados. Prueba con la marca, el
                                    modelo o parte del SKU.
                                </p>
                                <ul
                                    v-else
                                    id="quote-product-results"
                                    role="listbox"
                                    aria-label="Productos encontrados"
                                    class="max-h-96 overflow-y-auto"
                                >
                                    <li
                                        v-for="(p, index) in productResults"
                                        :id="`quote-product-${index}`"
                                        :key="p.product_id!"
                                        role="option"
                                        :aria-selected="activeProduct === index"
                                    >
                                        <button
                                            type="button"
                                            tabindex="-1"
                                            class="flex w-full items-center gap-3 px-3 py-3 text-left hover:bg-muted"
                                            :class="{
                                                'bg-muted':
                                                    activeProduct === index,
                                            }"
                                            @mousedown.prevent
                                            @click="addProduct(p)"
                                            @mouseenter="activeProduct = index"
                                        >
                                            <img
                                                :src="p.image"
                                                alt=""
                                                width="48"
                                                height="48"
                                                class="h-12 w-12 shrink-0 rounded border bg-muted object-contain"
                                            />
                                            <span class="min-w-0 flex-1">
                                                <SearchHighlight
                                                    :text="
                                                        p.name ?? p.description
                                                    "
                                                    :query="productQuery"
                                                    class="block text-sm font-medium"
                                                />
                                                <span
                                                    class="mt-1 block text-xs text-muted-foreground"
                                                    ><SearchHighlight
                                                        :text="
                                                            [
                                                                p.brand,
                                                                p.sku,
                                                                p.model,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' · ')
                                                        "
                                                        :query="productQuery"
                                                /></span>
                                                <span
                                                    class="mt-1 block text-xs text-muted-foreground"
                                                    >Local: {{ p.stock }} · En
                                                    24 h:
                                                    {{ p.stock_24h }}</span
                                                >
                                                <span
                                                    v-if="p.missing_since"
                                                    class="mt-1 block text-xs font-medium text-amber-600 dark:text-amber-400"
                                                    >No viene en la lista del proveedor desde el
                                                    {{ p.missing_since }}: confirma precio y existencia antes de cotizar.</span
                                                >
                                            </span>
                                            <span
                                                class="shrink-0 text-sm font-semibold tabular-nums"
                                                >{{
                                                    p.unit_price === null
                                                        ? 'Cotizar'
                                                        : money(
                                                              Number(
                                                                  p.unit_price,
                                                              ),
                                                          )
                                                }}</span
                                            >
                                        </button>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <EmptyState
                        v-if="!form.items.length"
                        title="Agrega una partida"
                        description="Busca un producto o captura una partida libre."
                        :icon="FileText"
                    />
                    <TransitionGroup
                        name="portal-list"
                        @before-leave="disableLeavingRow"
                        tag="ol"
                        class="portal-entry-list"
                    >
                        <li
                            v-for="(line, index) in form.items"
                            :key="lineKey(line)"
                            class="portal-quote-line"
                        >
                            <div class="portal-entry-header">
                                <p class="text-sm text-muted-foreground">
                                    Partida {{ index + 1
                                    }}<template v-if="line.sku">
                                        · {{ line.sku }}</template
                                    >
                                </p>
                                <div class="portal-entry-tools">
                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        :disabled="index === 0"
                                        :aria-label="`Subir partida ${index + 1}`"
                                        :id="`quote-move-${lineKey(line)}--1`"
                                        title="Subir partida"
                                        @click="move(index, -1)"
                                        ><ArrowUp aria-hidden="true"
                                    /></Button>
                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        :disabled="
                                            index === form.items.length - 1
                                        "
                                        :aria-label="`Bajar partida ${index + 1}`"
                                        :id="`quote-move-${lineKey(line)}-1`"
                                        title="Bajar partida"
                                        @click="move(index, 1)"
                                        ><ArrowDown aria-hidden="true"
                                    /></Button>
                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        :aria-label="`Quitar partida ${index + 1}`"
                                        title="Quitar partida"
                                        @click="removeLine(index)"
                                        ><Trash2 aria-hidden="true"
                                    /></Button>
                                </div>
                            </div>
                            <label class="grid gap-1">
                                <span class="sr-only"
                                    >Descripción de partida
                                    {{ index + 1 }}</span
                                >
                                <Input
                                    :id="`quote-line-${lineKey(line)}`"
                                    v-model="line.description"
                                    maxlength="255"
                                    placeholder="Descripción de la partida…"
                                    :aria-invalid="
                                        !!lineError(index, 'description')
                                    "
                                />
                                <InputError
                                    :message="lineError(index, 'description')"
                                />
                            </label>
                            <div class="portal-entry-values">
                                <label class="grid gap-1 text-sm"
                                    >Cantidad
                                    <Input
                                        v-model.number="line.quantity"
                                        type="number"
                                        inputmode="numeric"
                                        min="1"
                                        max="999"
                                        :aria-invalid="
                                            !!lineError(index, 'quantity')
                                        "
                                    />
                                    <InputError
                                        :message="lineError(index, 'quantity')"
                                    />
                                </label>
                                <label class="grid gap-1 text-sm"
                                    >Precio con IVA
                                    <Input
                                        v-model="line.unit_price"
                                        type="number"
                                        inputmode="decimal"
                                        min="0"
                                        step="0.01"
                                        placeholder="Por confirmar"
                                        :aria-invalid="
                                            !!lineError(index, 'unit_price')
                                        "
                                    />
                                    <InputError
                                        :message="
                                            lineError(index, 'unit_price')
                                        "
                                    />
                                </label>
                                <dl class="portal-entry-total">
                                    <dt>Importe</dt>
                                    <dd>
                                        {{
                                            lineTotal(line) === null
                                                ? 'Por confirmar'
                                                : money(lineTotal(line)!)
                                        }}
                                    </dd>
                                </dl>
                            </div>
                            <details
                                :open="
                                    Object.keys(fields).some((field) =>
                                        lineError(index, field as LineField),
                                    ) || undefined
                                "
                            >
                                <summary>
                                    Marca, modelo y garantía<template
                                        v-if="isOwner && line.unit_cost"
                                    >
                                        · Costo
                                        {{
                                            money(Number(line.unit_cost))
                                        }}</template
                                    >
                                </summary>
                                <div class="mt-2 grid gap-2 sm:grid-cols-3">
                                    <label
                                        v-for="(label, field) in fields"
                                        :key="field"
                                        class="grid gap-1 text-sm"
                                    >
                                        {{ label }}
                                        <Input
                                            v-model="line[field]"
                                            maxlength="255"
                                            :aria-invalid="
                                                !!lineError(index, field)
                                            "
                                        />
                                        <InputError
                                            :message="lineError(index, field)"
                                        />
                                    </label>
                                </div>
                            </details>
                            <InputError
                                v-for="field in ['product_id', 'sku'] as const"
                                :key="field"
                                :message="lineError(index, field)"
                            />
                        </li>
                    </TransitionGroup>
                    <p
                        v-if="form.errors.items"
                        class="p-3 text-sm text-destructive"
                        role="alert"
                        tabindex="-1"
                        data-quote-error
                    >
                        {{ form.errors.items }}
                    </p>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <label class="grid gap-1 text-sm"
                        >Notas para el cliente (salen en el PDF)<Textarea
                            v-model="form.notes"
                            :aria-invalid="!!form.errors.notes"
                            maxlength="2000"
                            rows="3"
                            class="rounded-md border px-3 py-2"
                        /><InputError :message="form.errors.notes" />
                    </label>
                    <label class="grid gap-1 text-sm"
                        >Notas internas<Textarea
                            v-model="form.internal_notes"
                            :aria-invalid="!!form.errors.internal_notes"
                            maxlength="2000"
                            rows="3"
                            class="rounded-md border px-3 py-2"
                        /><InputError :message="form.errors.internal_notes" />
                    </label>
                </div>
            </div>

            <!-- Resumen -->
            <aside
                class="portal-surface portal-quote-summary h-fit space-y-4 p-4"
            >
                <div class="portal-summary-heading">
                    <h2>Resumen</h2>
                    <span>MXN · IVA incluido</span>
                </div>
                <label class="grid gap-1 text-sm"
                    >Estado
                    <select
                        v-model="form.status"
                        :aria-invalid="!!form.errors.status"
                        class="rounded-md border px-3 py-2"
                    >
                        <option
                            v-for="(label, key) in statuses"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option></select
                    ><InputError :message="form.errors.status" />
                </label>
                <label class="grid gap-1 text-sm"
                    >Vigente hasta<Input
                        v-model="form.valid_until"
                        :aria-invalid="!!form.errors.valid_until"
                        type="date"
                        class="rounded-md border px-3 py-2" /><InputError
                        :message="form.errors.valid_until"
                /></label>
                <label class="grid gap-1 text-sm"
                    >Nombre del equipo (opcional)<Input
                        v-model="form.build_name"
                        maxlength="80"
                        :aria-invalid="!!form.errors.build_name"
                        class="rounded-md border px-3 py-2" /><InputError
                        :message="form.errors.build_name"
                /></label>
                <label class="grid gap-1 text-sm"
                    >Descuento con IVA<Input
                        v-model.number="form.discount"
                        :aria-invalid="!!form.errors.discount"
                        type="number"
                        min="0"
                        step="0.01"
                        class="rounded-md border px-3 py-2" /><InputError
                        :message="form.errors.discount"
                /></label>
                <dl class="space-y-1 border-t pt-3 text-sm">
                    <div class="flex justify-between">
                        <dt>Subtotal</dt>
                        <dd class="tabular-nums">{{ money(total / 1.16) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>IVA 16 %</dt>
                        <dd class="tabular-nums">
                            {{ money(total - total / 1.16) }}
                        </dd>
                    </div>
                    <div class="portal-summary-total">
                        <dt>{{ pending ? 'Total parcial' : 'Total' }}</dt>
                        <dd class="portal-total">{{ money(total) }}</dd>
                    </div>
                    <p
                        v-if="pending"
                        class="text-xs text-amber-700 dark:text-amber-300"
                    >
                        Hay partidas por confirmar.
                    </p>
                    <div
                        v-if="isOwner && margin !== null"
                        class="flex justify-between text-muted-foreground"
                    >
                        <dt>Margen guardado</dt>
                        <dd>{{ (margin * 100).toFixed(1) }}%</dd>
                    </div>
                </dl>
                <ModalFormError :message="message || form.errors.items" />
            </aside>
        </div>

        <!-- Barra fija para guardar (solo en página) -->
        <div v-if="!inModal" class="portal-quote-savebar">
            <p>
                <span>{{ pending ? 'Total parcial' : 'Total con IVA' }}</span>
                <strong>{{ money(total) }}</strong>
                <em v-if="form.isDirty">Cambios sin guardar</em>
            </p>
            <div class="flex gap-2">
                <Button variant="outline" as-child>
                    <Link :href="quoteIndex.url()">Volver</Link>
                </Button>
                <Button
                    class="portal-primary"
                    :disabled="form.processing"
                    :aria-busy="form.processing"
                    aria-keyshortcuts="Control+Enter Meta+Enter"
                    @click="save"
                >
                    <LoaderCircle
                        v-if="form.processing"
                        class="size-4 animate-spin"
                        aria-hidden="true"
                    />
                    {{
                        form.processing
                            ? 'Guardando…'
                            : quote
                              ? 'Guardar cambios'
                              : 'Crear cotización'
                    }}
                </Button>
            </div>
        </div>
    </section>
    <ModalActions
        label="Guardar cotización"
        :processing="form.processing"
        @submit="save"
    >
        <template #context>
            <span>{{ pending ? 'Total parcial' : 'Total con IVA' }}</span>
            <strong class="ml-2 text-foreground">{{ money(total) }}</strong>
        </template>
    </ModalActions>
</template>
