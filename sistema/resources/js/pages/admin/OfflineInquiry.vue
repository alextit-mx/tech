<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';
import { InquiryStore, searchLocal } from '@/inquiry/offline';
import type { InquiryData, InquiryDocument } from '@/inquiry/offline';

const userId = usePage().props.auth.user.id;
const data = ref<InquiryData>();
const offline = ref(
    !navigator.onLine || !!document.querySelector('meta[name="pos-offline"]'),
);
const query = ref('');
const tab = ref<'products' | 'customers' | 'quotes' | 'sales'>('products');
const tabs = [
    { key: 'products', label: 'Productos' },
    { key: 'customers', label: 'Clientes' },
    { key: 'quotes', label: 'Cotizaciones' },
    { key: 'sales', label: 'Ventas' },
] as const;
const selected = ref<InquiryDocument>();
const detailOpen = ref(false);
const pageNumber = ref(1);
const pageSize = 100;
const products = computed(() =>
    searchLocal(data.value?.products ?? [], query.value),
);
const customers = computed(() =>
    searchLocal(data.value?.customers ?? [], query.value),
);
const documents = computed(() =>
    searchLocal(
        tab.value === 'quotes'
            ? (data.value?.quotes ?? [])
            : (data.value?.sales ?? []),
        query.value,
    ),
);
const total = computed(() =>
    tab.value === 'products'
        ? products.value.length
        : tab.value === 'customers'
          ? customers.value.length
          : documents.value.length,
);
function visible<T>(rows: T[]) {
    return rows.slice(
        (pageNumber.value - 1) * pageSize,
        pageNumber.value * pageSize,
    );
}
watch([tab, query], () => {
    pageNumber.value = 1;
});
function money(value: string | null) {
    return value === null
        ? 'Por cotizar'
        : Number(value).toLocaleString('es-MX', {
              style: 'currency',
              currency: 'MXN',
          });
}
function date(value: string) {
    return new Date(
        value.length === 10 ? `${value}T12:00:00` : value,
    ).toLocaleDateString('es-MX');
}
const savedAt = computed(() => {
    if (!data.value) return '';
    const d = new Date(data.value.generated_at);
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
});
let store: InquiryStore | undefined;
let loggedOut = false;
async function read() {
    try {
        const snapshot = await store?.read();
        if (!loggedOut) data.value = snapshot;
    } catch {
        /* La pantalla vacía explica cómo preparar la copia. */
    }
}
const disconnected = () => {
    offline.value = true;
};
const connected = () => {
    offline.value = false;
};
const logout = (event: Event) => {
    if ((event as CustomEvent<number>).detail === userId) {
        loggedOut = true;
        data.value = undefined;
        selected.value = undefined;
        detailOpen.value = false;
    }
};
const storage = (event: StorageEvent) => {
    if (event.key === 'techcomputer-inquiry-updated') void read();
};
onMounted(() => {
    try {
        store = new InquiryStore(userId);
        void read();
    } catch {
        /* Sin IndexedDB se muestra el aviso inicial. */
    }
    window.addEventListener('inquiry-updated', read);
    window.addEventListener('inquiry-logout', logout);
    window.addEventListener('storage', storage);
    window.addEventListener('offline', disconnected);
    window.addEventListener('online', connected);
});
onBeforeUnmount(() => {
    window.removeEventListener('inquiry-updated', read);
    window.removeEventListener('inquiry-logout', logout);
    window.removeEventListener('storage', storage);
    window.removeEventListener('offline', disconnected);
    window.removeEventListener('online', connected);
});
function open(document: InquiryDocument) {
    selected.value = document;
    detailOpen.value = true;
}
</script>

<template>
    <Head title="Consulta sin internet" />

    <div class="space-y-3 p-4 md:p-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-xl font-semibold">Consulta sin internet</h1>
            <span class="text-sm text-muted-foreground"
                >Solo lectura · precios en MXN con IVA</span
            >
        </div>
        <p
            v-if="offline"
            role="status"
            class="rounded-md border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm"
        >
            Sin internet: solo consulta
        </p>
        <p v-if="data" class="text-sm text-muted-foreground">
            Datos guardados el {{ savedAt }}
        </p>
        <p v-else class="rounded-md border p-4 text-sm">
            Abre el portal una vez con internet en esta computadora para poder
            consultar sin conexión
        </p>
        <template v-if="data">
            <div
                role="tablist"
                aria-label="Datos de consulta"
                class="flex flex-wrap gap-1 border-b pb-2"
            >
                <Button
                    v-for="item in tabs"
                    :id="`tab-${item.key}`"
                    :key="item.key"
                    role="tab"
                    :aria-selected="tab === item.key"
                    aria-controls="inquiry-results"
                    :variant="tab === item.key ? 'default' : 'ghost'"
                    size="sm"
                    @click="tab = item.key"
                    >{{ item.label }}
                    <span class="text-xs opacity-70">{{
                        data[item.key].length
                    }}</span></Button
                >
            </div>
            <Input
                v-model="query"
                type="search"
                aria-label="Buscar en los datos guardados"
                placeholder="Buscar en los datos guardados…"
                class="max-w-xl"
            />
            <div
                id="inquiry-results"
                role="tabpanel"
                :aria-labelledby="`tab-${tab}`"
                class="overflow-x-auto rounded-md border"
            >
                <table
                    class="w-full text-left text-sm [&_td]:border-t [&_td]:px-3 [&_td]:py-2 [&_th]:bg-muted/50 [&_th]:px-3 [&_th]:py-2 [&_th]:font-medium"
                >
                    <template v-if="tab === 'products'">
                        <thead>
                            <tr>
                                <th>SKU / Marca / Modelo</th>
                                <th>Descripción / Categoría</th>
                                <th>Precio</th>
                                <th>Local / 24 h</th>
                                <th>Garantía</th>
                                <th>Publicado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="product in visible(products)"
                                :key="product.id"
                            >
                                <td>
                                    {{ product.sku }}
                                    <div class="text-xs text-muted-foreground">
                                        {{ product.brand }}
                                        {{ product.model }}
                                    </div>
                                </td>
                                <td>
                                    {{ product.description }}
                                    <div class="text-xs text-muted-foreground">
                                        {{ product.category }}
                                    </div>
                                </td>
                                <td class="whitespace-nowrap tabular-nums">
                                    {{ money(product.price) }}
                                </td>
                                <td class="tabular-nums">
                                    {{ product.stock }} /
                                    {{ product.stock_24h }}
                                </td>
                                <td>
                                    {{
                                        product.warranty_months === null
                                            ? 'No especificada'
                                            : `${product.warranty_months} meses`
                                    }}
                                </td>
                                <td>
                                    {{ product.is_published ? 'Sí' : 'No' }}
                                </td>
                            </tr>
                        </tbody>
                    </template>
                    <template v-else-if="tab === 'customers'">
                        <thead>
                            <tr>
                                <th>Nombre</th>
                                <th>Teléfono</th>
                                <th>Correo</th>
                                <th>RFC</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="customer in visible(customers)"
                                :key="customer.id"
                            >
                                <td>{{ customer.name }}</td>
                                <td>{{ customer.phone || '—' }}</td>
                                <td>{{ customer.email || '—' }}</td>
                                <td>{{ customer.rfc || '—' }}</td>
                            </tr>
                        </tbody>
                    </template>
                    <template v-else>
                        <thead>
                            <tr>
                                <th>Folio</th>
                                <th>Fecha</th>
                                <th>Cliente</th>
                                <th>Estado</th>
                                <th>
                                    {{
                                        tab === 'quotes'
                                            ? 'Vigencia'
                                            : 'Vendedor / Pagos'
                                    }}
                                </th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="doc in visible(documents)" :key="doc.id">
                                <td>
                                    <button
                                        type="button"
                                        class="font-medium text-primary underline-offset-4 hover:underline"
                                        @click="open(doc)"
                                    >
                                        {{ doc.folio }}
                                    </button>
                                    <div
                                        v-if="doc.offline_ref"
                                        class="text-xs text-muted-foreground"
                                    >
                                        {{ doc.offline_ref }}
                                    </div>
                                </td>
                                <td class="whitespace-nowrap">
                                    {{ date(doc.date) }}
                                </td>
                                <td>{{ doc.customer || '—' }}</td>
                                <td>{{ doc.status }}</td>
                                <td>
                                    <template v-if="tab === 'quotes'">{{
                                        doc.valid_until
                                            ? date(doc.valid_until)
                                            : '—'
                                    }}</template
                                    ><template v-else
                                        >{{ doc.seller }}
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{
                                                doc.payments
                                                    ?.map(
                                                        (p) =>
                                                            `${p.method}: ${money(p.amount)}`,
                                                    )
                                                    .join(' · ')
                                            }}
                                        </div></template
                                    >
                                </td>
                                <td class="whitespace-nowrap tabular-nums">
                                    {{ money(doc.total) }}
                                </td>
                            </tr>
                        </tbody>
                    </template>
                </table>
                <p v-if="!total" class="p-4 text-sm text-muted-foreground">
                    No hay resultados en los datos guardados.
                </p>
            </div>
            <div class="flex items-center gap-3 text-sm text-muted-foreground">
                <span>{{ total }} resultados · página {{ pageNumber }}</span
                ><Button
                    size="sm"
                    variant="outline"
                    :disabled="pageNumber === 1"
                    @click="pageNumber--"
                    >Anterior</Button
                ><Button
                    size="sm"
                    variant="outline"
                    :disabled="pageNumber * pageSize >= total"
                    @click="pageNumber++"
                    >Siguiente</Button
                >
            </div>
        </template>
    </div>
    <Dialog v-model:open="detailOpen">
        <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader
                ><DialogTitle>{{ selected?.folio }}</DialogTitle
                ><DialogDescription
                    >{{ selected?.customer || 'Sin cliente' }} ·
                    {{ selected?.status }} · Solo lectura</DialogDescription
                ></DialogHeader
            >
            <div v-if="selected" class="overflow-x-auto">
                <p class="mb-3 text-sm">
                    {{ date(selected.date)
                    }}<span v-if="selected.valid_until">
                        · Vigencia: {{ date(selected.valid_until) }}</span
                    ><span v-if="selected.offline_ref">
                        · {{ selected.offline_ref }}</span
                    >
                </p>
                <table
                    class="w-full text-sm [&_td]:border-t [&_td]:py-2 [&_th]:pb-2 [&_th]:text-left"
                >
                    <thead>
                        <tr>
                            <th>Descripción</th>
                            <th>Cantidad</th>
                            <th>Precio</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(item, index) in selected.items"
                            :key="index"
                        >
                            <td>{{ item.description }}</td>
                            <td>{{ item.quantity }}</td>
                            <td class="whitespace-nowrap">
                                {{ money(item.unit_price) }}
                            </td>
                            <td class="whitespace-nowrap">
                                {{ money(item.total) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p class="mt-3 text-right font-semibold">
                    Total: {{ money(selected.total) }}
                </p>
            </div>
        </DialogContent>
    </Dialog>
</template>
