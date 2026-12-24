<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { PackageSearch, Plus, ShieldCheck, Trash2 } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import CustomerPicker from '@/components/CustomerPicker.vue';
import type { PickedCustomer } from '@/components/CustomerPicker.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

type Item = {
    product_id: number | null;
    description: string;
    serial: string;
    months: number;
};
type Found = { id: number; name: string; detail: string; months: number };

const props = defineProps<{
    customer: PickedCustomer | null;
    items: Partial<Item>[];
    source: { quote_id?: number; service_order_id?: number; label?: string };
    terms: string;
}>();

// Fecha local (no UTC): en la tarde de México la de UTC ya es "mañana".
const today = (() => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
})();

const customer = ref<PickedCustomer | null>(props.customer);
const form = useForm({
    customer_id: props.customer?.id ?? null,
    quote_id: props.source.quote_id ?? null,
    service_order_id: props.source.service_order_id ?? null,
    starts_at: today,
    purchase_reference: '',
    terms: props.terms,
    notes: '',
    items: props.items.map((i) => ({
        product_id: i.product_id ?? null,
        description: i.description ?? '',
        serial: i.serial ?? '',
        months: i.months ?? 12,
    })) as Item[],
});

// Buscador del catálogo.
const query = ref('');
const results = ref<Found[]>([]);
const searching = ref(false);
const open = ref(false);
let timer = 0;
let pending: AbortController | null = null;

watch(query, (value) => {
    window.clearTimeout(timer);
    const term = value.trim();
    if (term.length < 2) {
        results.value = [];
        open.value = false;
        return;
    }
    timer = window.setTimeout(() => search(term), 250);
});

async function search(term: string) {
    pending?.abort();
    pending = new AbortController();
    searching.value = true;
    try {
        const response = await fetch(
            `/admin/warranties/products?q=${encodeURIComponent(term)}`,
            {
                headers: { Accept: 'application/json' },
                signal: pending.signal,
            },
        );
        results.value = response.ok ? await response.json() : [];
        open.value = true;
    } catch {
        // Búsqueda cancelada por una más nueva.
    } finally {
        searching.value = false;
    }
}

function pick(product: Found) {
    form.items.push({
        product_id: product.id,
        description: product.name,
        serial: '',
        months: product.months,
    });
    query.value = '';
    open.value = false;
}

function addManual() {
    form.items.push({
        product_id: null,
        description: query.value.trim(),
        serial: '',
        months: 12,
    });
    query.value = '';
    open.value = false;
}

function endsAt(months: number): string {
    if (!form.starts_at || !months) return '—';
    const date = new Date(`${form.starts_at}T12:00`);
    const day = date.getDate();
    date.setMonth(date.getMonth() + Number(months));
    if (date.getDate() !== day) date.setDate(0); // Sin desbordar (31 ene + 1 mes = 28/29 feb).
    return date.toLocaleDateString('es-MX');
}

const itemsError = computed(
    () =>
        form.errors.items ??
        Object.entries(form.errors).find(([key]) =>
            key.startsWith('items.'),
        )?.[1],
);

function save() {
    form.customer_id = customer.value?.id ?? null;
    form.post('/admin/warranties');
}

onBeforeUnmount(() => {
    window.clearTimeout(timer);
    pending?.abort();
});
</script>

<template>
    <Head title="Nueva garantía" />
    <section class="max-w-6xl space-y-5 p-6">
        <div>
            <Link
                href="/admin/warranties"
                class="text-sm text-muted-foreground underline"
                >← Garantías</Link
            >
            <h1 class="text-3xl font-bold">Nueva garantía</h1>
            <p class="text-sm text-muted-foreground">
                <template v-if="source.label"
                    >Desde {{ source.label }}.</template
                >
                <template v-else
                    >Registra la garantía de cualquier producto, aunque la venta
                    no haya pasado por el punto de venta.</template
                >
            </p>
        </div>

        <form
            class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_340px]"
            novalidate
            @submit.prevent="save"
        >
            <div class="space-y-5">
                <div class="rounded-xl border p-4">
                    <h2 class="mb-2 font-semibold">Cliente</h2>
                    <CustomerPicker
                        v-model="customer"
                        :error="form.errors.customer_id"
                    />
                </div>

                <div class="rounded-xl border">
                    <div class="space-y-3 border-b p-4">
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="font-semibold">Productos cubiertos</h2>
                            <span class="text-xs text-muted-foreground"
                                >{{ form.items.length }}
                                {{
                                    form.items.length === 1 ? 'pieza' : 'piezas'
                                }}</span
                            >
                        </div>
                        <div class="relative">
                            <PackageSearch
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input
                                v-model="query"
                                aria-label="Buscar producto del catálogo"
                                placeholder="Busca en el catálogo por nombre, modelo o SKU…"
                                class="pl-9"
                                autocomplete="off"
                                @keydown.enter.prevent="
                                    results[0]
                                        ? pick(results[0])
                                        : query.trim() && addManual()
                                "
                                @keydown.esc="open = false"
                                @focus="open = results.length > 0"
                            />
                            <div
                                v-if="open"
                                class="absolute inset-x-0 top-full z-20 mt-1 max-h-80 overflow-y-auto rounded-lg border bg-popover p-1 shadow-lg"
                                role="listbox"
                                aria-label="Productos encontrados"
                            >
                                <button
                                    v-for="product in results"
                                    :key="product.id"
                                    type="button"
                                    role="option"
                                    class="flex w-full items-center justify-between gap-3 rounded-md px-3 py-2 text-left hover:bg-muted focus-visible:bg-muted focus-visible:outline-none"
                                    @click="pick(product)"
                                >
                                    <span class="min-w-0">
                                        <span
                                            class="block truncate text-sm font-medium"
                                            >{{ product.name }}</span
                                        >
                                        <span
                                            v-if="product.detail"
                                            class="block truncate text-xs text-muted-foreground"
                                            >{{ product.detail }}</span
                                        >
                                    </span>
                                    <span
                                        class="shrink-0 rounded-full bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary"
                                        >{{ product.months }} meses</span
                                    >
                                </button>
                                <p
                                    v-if="!results.length && !searching"
                                    class="px-3 py-2 text-sm text-muted-foreground"
                                >
                                    No está en el catálogo.
                                </p>
                                <button
                                    type="button"
                                    class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-sm hover:bg-muted"
                                    @click="addManual"
                                >
                                    <Plus class="size-4" aria-hidden="true" />
                                    Agregar «{{ query.trim() }}» como pieza
                                    fuera del catálogo
                                </button>
                            </div>
                        </div>
                        <Button
                            variant="outline"
                            size="sm"
                            type="button"
                            @click="addManual"
                        >
                            <Plus class="size-4" aria-hidden="true" /> Pieza que
                            no está en el catálogo
                        </Button>
                    </div>

                    <div
                        v-for="(item, i) in form.items"
                        :key="i"
                        class="grid gap-2 border-b p-3 last:border-b-0 sm:grid-cols-[minmax(0,1fr)_180px_84px_110px_36px] sm:items-center"
                    >
                        <div class="min-w-0">
                            <Input
                                v-model="item.description"
                                :aria-label="`Producto o pieza ${i + 1}`"
                                placeholder="Producto o pieza"
                            />
                            <p class="mt-1 text-xs text-muted-foreground">
                                <span
                                    v-if="item.product_id"
                                    class="inline-flex items-center gap-1 text-primary"
                                    ><ShieldCheck
                                        class="size-3"
                                        aria-hidden="true"
                                    />
                                    Del catálogo</span
                                >
                                <span v-else>Fuera del catálogo</span>
                            </p>
                        </div>
                        <Input
                            v-model="item.serial"
                            :aria-label="`Número de serie ${i + 1}`"
                            placeholder="Número de serie"
                        />
                        <Input
                            v-model.number="item.months"
                            type="number"
                            min="1"
                            max="60"
                            :aria-label="`Meses de garantía ${i + 1}`"
                            title="Meses de garantía"
                        />
                        <p class="text-xs text-muted-foreground sm:text-right">
                            vence<br /><strong
                                class="text-sm text-foreground"
                                >{{ endsAt(item.months) }}</strong
                            >
                        </p>
                        <Button
                            variant="ghost"
                            size="icon"
                            type="button"
                            class="text-destructive"
                            :aria-label="`Quitar pieza ${i + 1}`"
                            @click="form.items.splice(i, 1)"
                        >
                            <Trash2 class="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                    <p
                        v-if="!form.items.length"
                        class="p-6 text-center text-sm text-muted-foreground"
                    >
                        Busca un producto arriba o agrega una pieza que no esté
                        en el catálogo.
                    </p>
                    <p
                        v-if="itemsError"
                        class="p-3 text-sm text-destructive"
                        role="alert"
                    >
                        {{ itemsError }}
                    </p>
                </div>
            </div>

            <aside class="space-y-5">
                <div class="space-y-3 rounded-xl border p-4">
                    <h2 class="font-semibold">Compra</h2>
                    <label class="grid gap-1 text-sm">
                        Fecha de compra
                        <Input
                            v-model="form.starts_at"
                            type="date"
                            :max="today"
                        />
                        <span class="text-xs text-muted-foreground"
                            >La garantía empieza a contar desde este día.</span
                        >
                        <span
                            v-if="form.errors.starts_at"
                            class="text-xs text-destructive"
                            >{{ form.errors.starts_at }}</span
                        >
                    </label>
                    <label class="grid gap-1 text-sm">
                        Comprobante
                        <Input
                            v-model="form.purchase_reference"
                            maxlength="80"
                            placeholder="Nota, ticket o factura (opcional)"
                        />
                        <span class="text-xs text-muted-foreground"
                            >Si la venta no se registró en el punto de venta,
                            anota su nota o ticket.</span
                        >
                    </label>
                </div>
                <div class="space-y-3 rounded-xl border p-4">
                    <label class="grid gap-1 text-sm">
                        Condiciones
                        <span class="text-xs text-muted-foreground"
                            >Salen en el PDF.</span
                        >
                        <Textarea v-model="form.terms" rows="4" />
                    </label>
                    <label class="grid gap-1 text-sm">
                        Notas internas
                        <span class="text-xs text-muted-foreground"
                            >Solo las ve el personal.</span
                        >
                        <Textarea
                            v-model="form.notes"
                            rows="2"
                            maxlength="2000"
                        />
                    </label>
                </div>
                <p
                    v-if="Object.keys(form.errors).length"
                    class="text-sm text-destructive"
                    role="alert"
                >
                    Revisa los campos marcados.
                </p>
                <Button class="w-full" :disabled="form.processing">
                    <ShieldCheck class="size-4" aria-hidden="true" /> Emitir
                    garantía
                </Button>
            </aside>
        </form>
    </section>
</template>
