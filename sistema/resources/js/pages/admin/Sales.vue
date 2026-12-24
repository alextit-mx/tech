<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { pos, sales as index } from '@/routes/admin';
import { show } from '@/routes/admin/sales';
import type { Pagination, SaleRecord } from '@/types/pos';
import { dateTime, money } from '@/types/pos';
const props = defineProps<{
    sales: Pagination<SaleRecord>;
    filters: {
        search?: string;
        from?: string;
        to?: string;
        seller?: string;
        status?: string;
        method?: string;
    };
    methods: Record<string, string>;
    totals: Record<string, string>;
    sellers: { id: number; name: string }[];
}>();
const filters = reactive({
    search: '',
    from: '',
    to: '',
    seller: '',
    status: '',
    method: '',
    ...props.filters,
});
function filter() {
    router.get(index.url(), filters, {
        preserveState: true,
        preserveScroll: true,
    });
}
</script>
<template>
    <Head title="Ventas" />
    <section class="min-w-0 space-y-5 p-4 lg:p-6">
        <header class="flex items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold">Ventas</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ sales.total }} ventas en el filtro
                </p>
            </div>
            <Button as-child><Link :href="pos.url()">Nueva venta</Link></Button>
        </header>
        <form
            class="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 xl:grid-cols-4"
            @submit.prevent="filter"
        >
            <label class="grid gap-1 text-sm sm:col-span-2"
                >Buscar por folio, cliente o serie<Input
                    v-model="filters.search"
                    placeholder="VTA, nombre o número de serie" /></label
            ><label class="grid gap-1 text-sm"
                >Desde<Input v-model="filters.from" type="date" /></label
            ><label class="grid gap-1 text-sm"
                >Hasta<Input v-model="filters.to" type="date" /></label
            ><label class="grid gap-1 text-sm"
                >Vendedor<select
                    v-model="filters.seller"
                    class="h-9 rounded-md border bg-background px-2"
                >
                    <option value="">Todos</option>
                    <option
                        v-for="seller in sellers"
                        :key="seller.id"
                        :value="seller.id"
                    >
                        {{ seller.name }}
                    </option>
                </select></label
            ><label class="grid gap-1 text-sm"
                >Estado<select
                    v-model="filters.status"
                    class="h-9 rounded-md border bg-background px-2"
                >
                    <option value="">Todos</option>
                    <option value="completed">Cobrada</option>
                    <option value="cancelled">Cancelada</option>
                </select></label
            ><label class="grid gap-1 text-sm"
                >Forma de pago<select
                    v-model="filters.method"
                    class="h-9 rounded-md border bg-background px-2"
                >
                    <option value="">Todas</option>
                    <option
                        v-for="(label, key) in methods"
                        :key="key"
                        :value="key"
                    >
                        {{ label }}
                    </option>
                </select></label
            ><Button class="self-end" type="submit">Filtrar</Button>
        </form>
        <div class="rounded-xl border p-4">
            <p class="mb-3 text-sm text-muted-foreground">
                Cobros de ventas vigentes en el filtro · Todos los pagos de cada
                venta
            </p>
            <dl class="grid grid-cols-2 gap-4 lg:grid-cols-5">
                <div v-for="(label, key) in methods" :key="key">
                    <dt class="text-xs text-muted-foreground">{{ label }}</dt>
                    <dd class="mt-1 text-lg font-semibold tabular-nums">
                        {{ money(totals[key]) }}
                    </dd>
                </div>
            </dl>
        </div>
        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="text-left text-muted-foreground">
                    <tr>
                        <th class="p-3">Folio / fecha</th>
                        <th class="p-3">Cliente</th>
                        <th class="p-3">Vendedor</th>
                        <th class="p-3">Estado</th>
                        <th class="p-3 text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="sale in sales.data"
                        :key="sale.id"
                        class="border-t"
                    >
                        <td class="p-3">
                            <Link
                                :href="show.url(sale.id)"
                                class="font-semibold underline"
                                >{{ sale.folio }}</Link
                            >
                            <p
                                v-if="sale.offline_ref"
                                class="text-xs text-muted-foreground"
                            >
                                Registrada sin conexión · {{ sale.offline_ref }}
                            </p>
                            <small
                                class="mt-1 block whitespace-nowrap text-muted-foreground"
                                >{{ dateTime(sale.created_at) }}</small
                            >
                        </td>
                        <td class="p-3">{{ sale.customer.name }}</td>
                        <td class="p-3">{{ sale.user.name }}</td>
                        <td class="p-3">
                            {{
                                sale.status === 'completed'
                                    ? 'Cobrada'
                                    : 'Cancelada'
                            }}
                        </td>
                        <td
                            class="p-3 text-right whitespace-nowrap tabular-nums"
                        >
                            {{ money(sale.total) }}
                        </td>
                    </tr>
                    <tr v-if="!sales.data.length">
                        <td
                            colspan="5"
                            class="p-8 text-center text-muted-foreground"
                        >
                            No hay ventas con estos filtros.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <nav
            class="flex items-center justify-between gap-3 text-sm"
            aria-label="Páginas de ventas"
        >
            <Link
                v-if="sales.prev_page_url"
                :href="sales.prev_page_url"
                class="underline"
                >Anterior</Link
            ><span
                >Página {{ sales.current_page }} de {{ sales.last_page }}</span
            ><Link
                v-if="sales.next_page_url"
                :href="sales.next_page_url"
                class="underline"
                >Siguiente</Link
            >
        </nav>
    </section>
</template>
