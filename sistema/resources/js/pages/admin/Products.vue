<script setup lang="ts">
import {
    ArrowDown,
    ArrowUp,
    Download,
    Eye,
    EyeOff,
    Pencil,
    Plus,
    Search,
    Star,
    Upload,
    X,
    Boxes,
} from '@lucide/vue';
import { Head, router } from '@inertiajs/vue3';
import { useDebounceFn, useMediaQuery } from '@vueuse/core';
import {
    computed,
    defineAsyncComponent,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import { notify } from '@/portal/notify';
import type { ProductImg } from '@/components/ImageUploader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import BulkActionBar from '@/components/portal/BulkActionBar.vue';
import EmptyState from '@/components/portal/EmptyState.vue';
import FilterBar from '@/components/portal/FilterBar.vue';
import PageHeader from '@/components/portal/PageHeader.vue';

import {
    create as createProduct,
    edit as editProduct,
    quick as quickProduct,
    bulkUpdate,
} from '@/routes/admin/products';
import { useModal, useModalRoute } from '@/composables/useModal';
import type { ModalOptions } from '@/composables/useModal';
import { modalData } from '@/composables/useModalForm';
import { useCrudList } from '@/composables/useCrudList';
import { firstError, http } from '@/lib/http';

type Row = {
    id: number;
    sku: string;
    name: string;
    slug: string;
    category_id: number;
    brand_id: number | null;
    short_description: string | null;
    cost: string | number | null;
    cost_currency: 'MXN' | 'USD';
    price: string | number | null;
    price_mode: 'show' | 'quote';
    stock: number;
    stock_24h: number;
    is_published: boolean;
    is_featured: boolean;
    warranty_months: number | null;
    category: { id: number; name: string } | null;
    brand: { id: number; name: string } | null;
    images: ProductImg[];
    price_below_cost: boolean;
    margin?: number | null;
};
type Filters = {
    search: string;
    category_id: string | number;
    brand_id: string | number;
    chip: string;
    sort: string;
    dir: string;
    per_page: number;
};

const props = defineProps<{
    products: {
        data: Row[];
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    counts: Record<string, number>;
    filters: Filters;
    categories: { id: number; name: string }[];
    brands: { id: number; name: string }[];
    canBulk: boolean;
    outletVisible?: boolean;
    canMargins: boolean;
}>();

const chips = [
    { key: '', label: 'Todos', count: 'all' },
    { key: 'pending_specs', label: 'Ficha pendiente' },
    { key: 'no_photo', label: 'Sin foto' },
    { key: 'no_price', label: 'Sin precio' },
    { key: 'no_stock', label: 'Sin existencias' },
    { key: 'hidden', label: 'Ocultos en web' },
    { key: 'remate', label: 'Remates / caja abierta' },
    { key: 'featured', label: 'Destacados' },
];

const f = reactive<Filters>({ ...props.filters });
const loading = ref(false);
const selected = ref<number[]>([]);
const searchEl = ref<{ $el: HTMLInputElement } | null>(null);
const money = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
    maximumFractionDigits: 2,
});

function load(extra: Partial<Filters> & { page?: number } = {}) {
    Object.assign(f, extra);
    const query = Object.fromEntries(
        Object.entries({ ...f, page: extra.page }).filter(
            ([, v]) => v !== '' && v !== null && v !== undefined,
        ),
    );
    router.get('/admin/products', query, {
        preserveState: true,
        preserveScroll: !extra.page,
        replace: true,
        only: ['products', 'counts', 'filters'],
    });
}
const searchLater = useDebounceFn(() => load(), 300);
// El Excel lleva los mismos filtros, chip y orden que la tabla, pero todas las páginas.
const exportUrl = computed(() => {
    const q = new URLSearchParams(
        Object.entries(f)
            .filter(([k, v]) => k !== 'per_page' && v !== '' && v != null)
            .map(([k, v]) => [k, String(v)]),
    ).toString();

    return `/admin/products/export${q ? `?${q}` : ''}`;
});
watch(() => f.search, searchLater);
watch(
    () => props.products.data,
    () =>
        (selected.value = selected.value.filter((id) =>
            props.products.data.some((p) => p.id === id),
        )),
);

function orderCompact(event: Event) {
    const [sort, dir] = (event.target as HTMLSelectElement).value.split(':');
    load({ sort, dir });
}

function sortBy(col: string) {
    load({
        sort: col,
        dir: f.sort === col && f.dir === 'desc' ? 'asc' : 'desc',
    });
}

const allChecked = computed({
    get: () =>
        props.products.data.length > 0 &&
        props.products.data.every((p) => selected.value.includes(p.id)),
    set: (on: boolean) =>
        (selected.value = on ? props.products.data.map((p) => p.id) : []),
});

const thumb = (p: Row) =>
    p.images[0] ? `/uploads/${p.images[0].path}` : '/img/producto-sin-foto.svg';
const priceLabel = (p: Row) =>
    p.price_mode === 'quote' || !Number(p.price)
        ? 'Cotizar'
        : money.format(Number(p.price));

const { open } = useModal();
const { refresh, changed, pending, quick } = useCrudList([
    'products',
    'counts',
    'pendingSpecsCount',
]);
const ProductForm = defineAsyncComponent(
    () => import('@/pages/admin/ProductForm.vue'),
);
const ProductDetails = defineAsyncComponent(
    () => import('@/components/portal/modal/ProductDetails.vue'),
);
const ProductBulkForm = defineAsyncComponent(
    () => import('@/components/portal/modal/ProductBulkForm.vue'),
);
const PriceImportDialog = defineAsyncComponent(
    () => import('@/components/portal/PriceImportDialog.vue'),
);
const importOpen = ref(false);
const wideFilters = useMediaQuery('(min-width: 1280px)');

function product(id?: number, view = false, photos = false): ModalOptions {
    return {
        title: view
            ? 'Detalle de producto'
            : id
              ? (props.products.data.find((row) => row.id === id)?.name ??
                'Editar producto')
              : 'Nuevo producto',
        size: 'large',
        query: id
            ? view
                ? { ver: id }
                : photos
                  ? { editar: id, fotos: 1 }
                  : { editar: id }
            : { nuevo: 1 },
        component: view ? ProductDetails : ProductForm,
        load: () => modalData(id ? editProduct.url(id) : createProduct.url()),
        props: { photos, onPhotos: () => void refresh(id) },
        onSaved: async (result: { id: number; photos: boolean }) => {
            await refresh(result.id, 'Producto guardado.');
            if (result.photos) open(product(result.id, false, true));
        },
    };
}
useModalRoute((query) => {
    if (query.get('nuevo') === '1') return product();
    const id = Number(query.get('editar') ?? query.get('ver'));
    if (Number.isInteger(id) && id > 0)
        return product(id, query.has('ver'), query.get('fotos') === '1');
});

const visibility = reactive(new Map<string, boolean>());
function flag(row: Row, field: 'is_published' | 'is_featured') {
    return visibility.get(row.id + field) ?? row[field];
}
async function toggle(row: Row, field: 'is_published' | 'is_featured') {
    const key = row.id + field;
    const value = !flag(row, field);
    await quick(
        row.id,
        'PATCH',
        quickProduct.url(row.id),
        { [field]: value },
        () => {
            visibility.set(key, value);
            return () => visibility.delete(key);
        },
    );
    visibility.delete(key);
}

async function bulk(action: string) {
    const ids = [...selected.value];
    const result = await http('POST', bulkUpdate.url(), {
        product_ids: ids,
        action,
    });
    if (!result.ok || !result.data) {
        notify.error(firstError(result.data));
        return;
    }
    selected.value = [];
    void refresh(undefined, `${ids.length} producto(s) actualizados.`);
}
function openBulk(pricing: boolean, event: Event) {
    const products = [...selected.value];
    open(
        {
            title: pricing
                ? 'Ajustar precios seleccionados'
                : 'Cambiar categoría',
            description: `${products.length} producto(s) seleccionado(s).`,
            size: 'medium',
            component: ProductBulkForm,
            props: { products, categories: props.categories, pricing },
            onSaved: () => {
                if (!pricing) selected.value = [];
                void refresh(
                    products.length === 1 ? products[0] : undefined,
                    pricing ? 'Precios ajustados.' : 'Categoría actualizada.',
                );
            },
        },
        event,
    );
}

/* La tecla / enfoca el buscador; indicador de carga en las visitas. */
function onKey(e: KeyboardEvent) {
    const target = e.target as HTMLElement;
    if (
        e.defaultPrevented ||
        e.ctrlKey ||
        e.metaKey ||
        e.altKey ||
        target.closest(
            'input, textarea, select, [contenteditable], [role="dialog"]',
        )
    )
        return;
    if (e.key === '/') {
        e.preventDefault();
        searchEl.value?.$el.focus();
    }
}
const offs: Array<() => void> = [];
onMounted(() => {
    window.addEventListener('keydown', onKey);
    offs.push(
        router.on('start', (e) => {
            if (
                !e.detail.visit.only.includes('counts') ||
                e.detail.visit.only.length > 1
            )
                loading.value = true;
        }),
    );
    offs.push(router.on('finish', () => (loading.value = false)));
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    offs.forEach((off) => off());
});

const pages = computed(() => {
    const { current_page: c, last_page: l } = props.products;
    const set = new Set(
        [1, l, c - 1, c, c + 1].filter((n) => n >= 1 && n <= l),
    );
    return [...set].sort((a, b) => a - b);
});
const field = 'h-9 rounded-md border bg-background px-2 text-sm';
</script>

<template>
    <Head title="Productos" />
    <section class="portal-pilot portal-products">
        <PageHeader
            title="Productos"
            :description="`${counts.all.toLocaleString('es-MX')} en catálogo`"
        >
            <template #actions>
                <Button variant="outline" as-child>
                    <a
                        :href="exportUrl"
                        download
                        title="Descarga lo que muestra el listado, con los filtros que tengas puestos"
                        ><Download class="size-4" /> Descargar Excel</a
                    >
                </Button>
                <Button
                    v-if="canBulk"
                    variant="outline"
                    title="Actualiza precios y agrega productos nuevos desde un Excel; nunca borra ni oculta productos"
                    @click="importOpen = true"
                >
                    <Upload class="size-4" aria-hidden="true" /> Subir Excel de
                    precios
                </Button>
                <Button class="portal-primary" @click="open(product(), $event)">
                    <Plus class="size-4" aria-hidden="true" /> Nuevo producto
                </Button>
            </template>
        </PageHeader>

        <FilterBar label="Filtrar productos">
            <div class="portal-filter-search relative">
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    ref="searchEl"
                    v-model="f.search"
                    placeholder="Nombre, SKU o marca…"
                    title="Buscar productos (/)"
                    aria-keyshortcuts="/"
                    name="search"
                    autocomplete="off"
                    aria-label="Buscar productos"
                    class="pl-8"
                />
            </div>
            <details
                class="portal-product-more"
                :open="wideFilters || undefined"
                :key="String(wideFilters)"
            >
                <summary class="portal-chip">Más filtros</summary>
                <div class="portal-product-filter-options">
                    <select
                        v-model="f.category_id"
                        :class="field"
                        aria-label="Categoría"
                        @change="load()"
                    >
                        <option value="">Todas las categorías</option>
                        <option
                            v-for="c in categories"
                            :key="c.id"
                            :value="c.id"
                        >
                            {{ c.name }}
                        </option>
                    </select>
                    <select
                        v-model="f.brand_id"
                        :class="field"
                        aria-label="Marca"
                        @change="load()"
                    >
                        <option value="">Todas las marcas</option>
                        <option v-for="b in brands" :key="b.id" :value="b.id">
                            {{ b.name }}
                        </option>
                    </select>
                    <select
                        v-model.number="f.per_page"
                        :class="field"
                        aria-label="Por página"
                        @change="load()"
                    >
                        <option :value="25">25 por página</option>
                        <option :value="50">50 por página</option>
                        <option :value="100">100 por página</option>
                    </select>
                    <select
                        :class="field"
                        :value="`${f.sort}:${f.dir}`"
                        aria-label="Ordenar productos"
                        @change="orderCompact"
                    >
                        <option value="updated:desc">
                            Actualizados recientemente
                        </option>
                        <option value="updated:asc">
                            Actualización más antigua
                        </option>
                        <option value="name:asc">Nombre (A–Z)</option>
                        <option value="name:desc">Nombre (Z–A)</option>
                        <option value="price:asc">Menor precio</option>
                        <option value="price:desc">Mayor precio</option>
                        <option value="stock:asc">Menos existencias</option>
                        <option value="stock:desc">Más existencias</option>
                    </select>
                </div>
            </details>
            <template #chips>
                <button
                    v-for="c in chips"
                    :key="c.key"
                    type="button"
                    class="portal-chip"
                    :aria-pressed="f.chip === c.key"
                    @click="load({ chip: c.key })"
                >
                    {{ c.label }}
                    <span class="portal-chip-count">{{
                        counts[c.count ?? c.key] ?? 0
                    }}</span>
                </button>
            </template>
        </FilterBar>

        <div class="relative" :aria-busy="loading">
            <p v-if="loading" class="sr-only" role="status">
                Cargando productos…
            </p>
            <div
                v-if="loading"
                class="portal-table-progress portal-skeleton"
                aria-hidden="true"
            />
            <div
                v-if="products.data.length"
                class="portal-surface portal-table portal-product-table"
                :class="{ 'opacity-60': loading }"
            >
                <table class="w-full text-left text-sm">
                    <thead
                        class="bg-muted/60 text-xs text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="w-10 p-3">
                                <input
                                    v-model="allChecked"
                                    type="checkbox"
                                    aria-label="Seleccionar todos"
                                />
                            </th>
                            <th class="p-3">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1"
                                    @click="sortBy('name')"
                                >
                                    Producto
                                    <ArrowUp
                                        v-if="
                                            f.sort === 'name' && f.dir === 'asc'
                                        "
                                        class="size-3"
                                    /><ArrowDown
                                        v-else-if="f.sort === 'name'"
                                        class="size-3"
                                    />
                                </button>
                            </th>
                            <th class="p-3">Categoría</th>
                            <th class="p-3 text-right">Costo</th>
                            <th class="p-3">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1"
                                    @click="sortBy('price')"
                                >
                                    Precio con IVA
                                    <ArrowUp
                                        v-if="
                                            f.sort === 'price' &&
                                            f.dir === 'asc'
                                        "
                                        class="size-3"
                                    /><ArrowDown
                                        v-else-if="f.sort === 'price'"
                                        class="size-3"
                                    />
                                </button>
                            </th>
                            <th v-if="canMargins" class="p-3 text-right">
                                Margen
                            </th>
                            <th
                                class="p-3"
                                title="En el local: entrega inmediata"
                            >
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1"
                                    @click="sortBy('stock')"
                                >
                                    Inmediata
                                    <ArrowUp
                                        v-if="
                                            f.sort === 'stock' &&
                                            f.dir === 'asc'
                                        "
                                        class="size-3"
                                    /><ArrowDown
                                        v-else-if="f.sort === 'stock'"
                                        class="size-3"
                                    />
                                </button>
                            </th>
                            <th class="p-3" title="Llega al día siguiente">
                                24 h
                            </th>
                            <th class="p-3">Web</th>
                            <th class="w-10 p-3"></th>
                        </tr>
                    </thead>
                    <TransitionGroup name="portal-list" tag="tbody">
                        <tr
                            v-for="p in products.data"
                            :key="p.id"
                            class="border-t align-middle hover:bg-muted/40"
                            :class="{
                                'bg-primary/5': selected.includes(p.id),
                                'portal-record-updated': changed === p.id,
                            }"
                        >
                            <td class="p-3">
                                <input
                                    v-model="selected"
                                    type="checkbox"
                                    :value="p.id"
                                    :aria-label="`Seleccionar ${p.name}`"
                                />
                            </td>
                            <td class="p-2">
                                <button
                                    type="button"
                                    class="flex items-center gap-3 text-left"
                                    @click="open(product(p.id, true), $event)"
                                >
                                    <img
                                        :src="thumb(p)"
                                        alt=""
                                        class="size-10 shrink-0 rounded-md border bg-muted object-cover"
                                        loading="lazy"
                                    />
                                    <span class="min-w-0">
                                        <span
                                            class="line-clamp-2 font-medium hover:underline"
                                            >{{ p.name }}</span
                                        >
                                        <span
                                            class="block text-xs text-muted-foreground"
                                            >{{ p.sku
                                            }}<template v-if="p.brand">
                                                · {{ p.brand.name }}</template
                                            ><template
                                                v-if="p.short_description"
                                            >
                                                ·
                                                <b
                                                    class="text-amber-600 dark:text-amber-300"
                                                    >{{
                                                        p.short_description
                                                    }}</b
                                                ></template
                                            ></span
                                        >
                                    </span>
                                </button>
                            </td>
                            <td class="p-3 text-muted-foreground">
                                {{ p.category?.name }}
                            </td>
                            <td
                                class="p-3 text-right whitespace-nowrap tabular-nums"
                            >
                                {{
                                    p.cost === null
                                        ? '—'
                                        : `$${p.cost} ${p.cost_currency}`
                                }}
                            </td>
                            <td
                                class="text-right font-semibold whitespace-nowrap"
                                :class="{
                                    'text-amber-700 dark:text-amber-400':
                                        p.price_below_cost,
                                }"
                            >
                                {{ priceLabel(p) }}
                            </td>
                            <td
                                v-if="canMargins"
                                class="p-3 text-right tabular-nums"
                            >
                                {{
                                    p.margin == null
                                        ? '—'
                                        : `${(p.margin * 100).toFixed(1)}%`
                                }}
                            </td>
                            <td class="text-right">{{ p.stock }}</td>
                            <td class="text-right">{{ p.stock_24h }}</td>
                            <td class="p-2">
                                <span class="flex gap-1">
                                    <button
                                        type="button"
                                        class="portal-control rounded-md p-1.5 hover:bg-muted"
                                        :class="
                                            flag(p, 'is_published')
                                                ? 'text-emerald-800 dark:text-emerald-300'
                                                : 'text-muted-foreground'
                                        "
                                        :title="
                                            flag(p, 'is_published')
                                                ? 'Publicado (clic para ocultar)'
                                                : 'Oculto (clic para publicar)'
                                        "
                                        :disabled="pending.has(p.id)"
                                        :aria-pressed="flag(p, 'is_published')"
                                        @click="toggle(p, 'is_published')"
                                    >
                                        <Eye
                                            v-if="flag(p, 'is_published')"
                                            class="size-4"
                                        /><EyeOff v-else class="size-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="portal-control rounded-md p-1.5 hover:bg-muted"
                                        :class="
                                            flag(p, 'is_featured')
                                                ? 'text-amber-500'
                                                : 'text-muted-foreground'
                                        "
                                        :title="
                                            flag(p, 'is_featured')
                                                ? 'Destacado'
                                                : 'Destacar'
                                        "
                                        :disabled="pending.has(p.id)"
                                        :aria-pressed="flag(p, 'is_featured')"
                                        @click="toggle(p, 'is_featured')"
                                    >
                                        <Star
                                            class="size-4"
                                            :fill="
                                                flag(p, 'is_featured')
                                                    ? 'currentColor'
                                                    : 'none'
                                            "
                                        />
                                    </button>
                                </span>
                            </td>
                            <td class="p-2">
                                <button
                                    type="button"
                                    class="portal-control rounded-md p-1.5 hover:bg-muted"
                                    aria-label="Edición rápida"
                                    @click="open(product(p.id), $event)"
                                >
                                    <Pencil class="size-4" />
                                </button>
                            </td>
                        </tr>
                    </TransitionGroup>
                </table>
            </div>

            <div v-if="products.data.length" class="portal-product-compact">
                <label class="portal-chip self-start">
                    <input v-model="allChecked" type="checkbox" /> Seleccionar
                    todos
                </label>
                <TransitionGroup
                    name="portal-list"
                    tag="ul"
                    class="grid gap-2"
                    :class="{ 'opacity-60': loading }"
                >
                    <li
                        v-for="p in products.data"
                        :key="p.id"
                        class="portal-surface portal-product-item"
                        :class="{ 'portal-record-updated': changed === p.id }"
                    >
                        <label class="portal-check-target">
                            <input
                                v-model="selected"
                                type="checkbox"
                                :value="p.id"
                                :aria-label="`Seleccionar ${p.name}`"
                            />
                        </label>
                        <button
                            type="button"
                            class="flex min-w-0 flex-1 gap-3 text-left"
                            @click="open(product(p.id, true), $event)"
                        >
                            <img
                                :src="thumb(p)"
                                alt=""
                                class="size-14 shrink-0 rounded-lg border bg-muted object-cover"
                                width="56"
                                height="56"
                                loading="lazy"
                            />
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block text-sm font-semibold wrap-anywhere"
                                    >{{ p.name }}</span
                                >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ p.sku }} · {{ p.category?.name }}</span
                                >
                                <span
                                    class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs"
                                >
                                    <b class="text-sm">{{ priceLabel(p) }}</b>
                                    <span
                                        >Inmediata {{ p.stock }} · 24 h
                                        {{ p.stock_24h }}</span
                                    >
                                    <span
                                        :class="
                                            flag(p, 'is_published')
                                                ? 'text-emerald-800 dark:text-emerald-300'
                                                : 'text-muted-foreground'
                                        "
                                        >{{
                                            flag(p, 'is_published')
                                                ? 'Publicado'
                                                : 'Oculto'
                                        }}</span
                                    >
                                </span>
                            </span>
                        </button>
                        <button
                            class="portal-control portal-product-edit"
                            :aria-label="`Edición rápida de ${p.name}`"
                            @click="open(product(p.id), $event)"
                        >
                            <Pencil :size="16" aria-hidden="true" />
                        </button>
                    </li>
                </TransitionGroup>
            </div>

            <EmptyState
                v-if="!products.data.length && !loading"
                class="portal-surface"
                :icon="Boxes"
                :title="
                    counts.all ? 'Sin coincidencias' : 'Aún no hay productos'
                "
                :description="
                    counts.all
                        ? 'Prueba con otro nombre o quita los filtros.'
                        : 'Agrega el primer producto al catálogo.'
                "
            >
                <Button
                    v-if="counts.all"
                    variant="outline"
                    @click="
                        load({
                            search: '',
                            category_id: '',
                            brand_id: '',
                            chip: '',
                        })
                    "
                    >Quitar filtros</Button
                >
                <Button
                    v-else
                    class="portal-primary"
                    @click="open(product(), $event)"
                    >Nuevo producto</Button
                >
            </EmptyState>
            <div
                v-if="loading && !products.data.length"
                class="grid gap-2"
                aria-hidden="true"
            >
                <div v-for="n in 6" :key="n" class="portal-skeleton" />
            </div>
        </div>

        <nav
            v-if="products.last_page > 1"
            class="flex flex-wrap items-center justify-between gap-2 text-sm"
            aria-label="Páginas"
        >
            <span class="text-muted-foreground"
                >{{ products.from }}–{{ products.to }} de
                {{ products.total }}</span
            >
            <span class="flex gap-1">
                <template v-for="(n, i) in pages" :key="n">
                    <span
                        v-if="i > 0 && n - pages[i - 1] > 1"
                        class="px-1 text-muted-foreground"
                        >…</span
                    >
                    <button
                        type="button"
                        class="portal-control rounded-md border px-2 py-1.5 tabular-nums"
                        :aria-current="
                            n === products.current_page ? 'page' : undefined
                        "
                        :class="
                            n === products.current_page
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'hover:bg-muted'
                        "
                        @click="load({ page: n })"
                    >
                        {{ n }}
                    </button>
                </template>
            </span>
        </nav>

        <BulkActionBar :count="selected.length">
            <Button size="sm" variant="outline" @click="bulk('publish')"
                ><Eye class="size-4" /> Publicar</Button
            >
            <Button size="sm" variant="outline" @click="bulk('hide')"
                ><EyeOff class="size-4" /> Ocultar</Button
            >
            <Button size="sm" variant="outline" @click="bulk('feature')"
                ><Star class="size-4" /> Destacar</Button
            >
            <Button size="sm" variant="outline" @click="bulk('unfeature')"
                >Quitar destacado</Button
            >
            <Button size="sm" variant="outline" @click="openBulk(false, $event)"
                >Cambiar categoría</Button
            >
            <Button
                v-if="canBulk"
                size="sm"
                variant="outline"
                @click="openBulk(true, $event)"
                >Ajustar precio</Button
            >
            <button
                type="button"
                class="portal-control ml-auto rounded-md p-1.5 hover:bg-muted"
                aria-label="Quitar selección"
                @click="selected = []"
            >
                <X class="size-4" />
            </button>
        </BulkActionBar>
        <PriceImportDialog
            v-if="canBulk"
            v-model:open="importOpen"
            :outlet-visible="outletVisible"
            @applied="refresh()"
        />
    </section>
</template>
