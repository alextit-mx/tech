<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    Banknote,
    Boxes,
    CalendarCheck,
    Contact,
    Inbox,
    Plus,
    ShoppingCart,
    Wrench,
} from '@lucide/vue';
import PageHeader from '@/components/portal/PageHeader.vue';
import EmptyState from '@/components/portal/EmptyState.vue';
import StatCard from '@/components/portal/StatCard.vue';
import {
    cash,
    customers,
    pos,
    products,
    quotes,
    sales,
    service as serviceUrl,
} from '@/routes/admin';
import {
    create as createQuote,
    take as takeQuote,
} from '@/routes/admin/quotes';

defineProps<{
    salesToday: { count: number; total: number };
    stats: {
        count: number;
        amount: number;
        accepted: number;
        acceptedAmount: number;
        new: number;
    };
    sellers: {
        id: number;
        name: string;
        month_count: number;
        month_accepted: number | null;
    }[];
    margin: { amount: number; percent: number } | null;
    recent: {
        id: number;
        folio: string;
        source: string;
        total: string;
        build_name: string | null;
        created_at: string;
        customer: { name: string } | null;
    }[];
    service: { statuses: Record<string, string>; open: Record<string, number> };
    expiring: {
        warranties: { folio: string; customer: string; ends_at: string }[];
        plans: { folio: string; customer: string; ends_at: string }[];
    };
}>();

const shortDate = (d: string) =>
    new Date(`${d}T12:00`).toLocaleDateString('es-MX', {
        day: 'numeric',
        month: 'short',
    });

const page = usePage();
const isOwner = computed(() => page.props.auth.user.role === 'owner');
const money = (n: number | string | null) =>
    '$' +
    Number(n ?? 0).toLocaleString('es-MX', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
const sources: Record<string, string> = {
    admin: 'Mostrador',
    web: 'Tienda en línea',
    builder: 'Configurador',
};
const month = new Date().toLocaleDateString('es-MX', {
    month: 'long',
    year: 'numeric',
});

function take(id: number) {
    router.post(takeQuote.url(id));
}
</script>

<template>
    <Head title="Inicio" />
    <section class="portal-pilot">
        <PageHeader title="Inicio" :description="`Resumen de ${month}`">
            <template #actions>
                <Button class="portal-primary" as-child>
                    <Link :href="createQuote.url()"
                        ><Plus aria-hidden="true" />Nueva cotización</Link
                    >
                </Button>
            </template>
        </PageHeader>

        <nav class="portal-shortcuts" aria-label="Accesos directos">
            <Link
                v-if="page.props.auth.canSell"
                :href="pos.url()"
                class="portal-control"
                ><ShoppingCart :size="17" aria-hidden="true" /> Punto de
                venta</Link
            >
            <Link
                v-if="page.props.auth.canSell"
                :href="cash.url()"
                class="portal-control"
                ><Banknote :size="17" aria-hidden="true" /> Mi caja</Link
            >
            <Link :href="products.url()" class="portal-control"
                ><Boxes :size="17" aria-hidden="true" /> Ver productos</Link
            >
            <Link :href="customers.url()" class="portal-control"
                ><Contact :size="17" aria-hidden="true" /> Clientes</Link
            >
        </nav>

        <div class="portal-kpis" aria-label="Cifras del mostrador">
            <StatCard
                label="Ventas de hoy"
                :value="salesToday.count"
                :detail="`${money(salesToday.total)} cobrado`"
                :href="page.props.auth.canSell ? sales.url() : undefined"
            />
            <StatCard
                label="Cotizaciones del mes"
                :value="stats.count"
                :detail="`${money(stats.amount)} cotizado`"
                :href="quotes.url()"
            />
            <StatCard
                label="Aceptadas"
                :value="stats.accepted"
                :detail="`${money(stats.acceptedAmount)} vendido`"
            />
            <StatCard
                label="Nuevas sin atender"
                :value="stats.new"
                detail="Tienda y configurador"
                :href="quotes.url({ query: { new: 1 } })"
            />
            <StatCard
                v-if="isOwner"
                label="Margen estimado"
                :value="margin ? margin.percent * 100 : null"
                :detail="
                    margin
                        ? `${money(margin.amount)} sin IVA`
                        : 'Sin ventas aceptadas'
                "
                percent
            />
        </div>

        <div class="portal-dashboard-grid">
            <div class="portal-surface">
                <div class="portal-panel-heading">
                    <h2>Actividad reciente</h2>
                    <Link :href="quotes.url({ query: { new: 1 } })"
                        >Ver nuevas cotizaciones</Link
                    >
                </div>
                <EmptyState
                    v-if="!recent.length"
                    title="Estás al día"
                    description="Aquí llegan las cotizaciones de la tienda y del configurador."
                    :icon="Inbox"
                />
                <TransitionGroup
                    name="portal-list"
                    tag="ul"
                    class="portal-dashboard-list"
                >
                    <li
                        v-for="q in recent"
                        :key="q.id"
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="min-w-0 wrap-anywhere">
                            <p class="font-semibold">
                                {{ q.folio
                                }}<template v-if="q.customer">
                                    · {{ q.customer.name }}</template
                                >
                            </p>
                            <p class="text-sm text-muted-foreground">
                                {{ sources[q.source]
                                }}{{
                                    q.build_name ? ` · ${q.build_name}` : ''
                                }}
                                · {{ money(q.total) }}
                            </p>
                        </div>
                        <Button variant="outline" @click="take(q.id)"
                            >Tomar</Button
                        >
                    </li>
                </TransitionGroup>
            </div>
            <div class="portal-surface portal-table">
                <div class="portal-panel-heading">
                    <h2>
                        {{ isOwner ? 'Por vendedor' : 'Mis números del mes' }}
                    </h2>
                </div>
                <table class="text-sm">
                    <thead class="text-left">
                        <tr>
                            <th scope="col">Nombre</th>
                            <th scope="col" class="text-right">Cotizaciones</th>
                            <th scope="col" class="text-right">Vendido</th>
                        </tr>
                    </thead>
                    <TransitionGroup name="portal-list" tag="tbody">
                        <tr v-for="s in sellers" :key="s.id" class="border-t">
                            <td class="font-medium">{{ s.name }}</td>
                            <td class="text-right">{{ s.month_count }}</td>
                            <td class="text-right">
                                {{ money(s.month_accepted) }}
                            </td>
                        </tr>
                    </TransitionGroup>
                </table>
            </div>
            <div class="portal-surface">
                <div class="portal-panel-heading">
                    <h2>Equipos en el local</h2>
                    <Link :href="serviceUrl.url()">Ver órdenes</Link>
                </div>
                <EmptyState
                    v-if="!Object.keys(service.open).length"
                    title="Sin equipos en servicio"
                    :icon="Wrench"
                />
                <TransitionGroup
                    v-else
                    name="portal-list"
                    tag="div"
                    class="flex flex-wrap gap-2 p-4"
                >
                    <Link
                        v-for="(total, status) in service.open"
                        :key="status"
                        :href="serviceUrl.url({ query: { status } })"
                        class="portal-chip"
                        :class="{ 'bg-accent': status === 'ready' }"
                    >
                        {{ service.statuses[status] }} <span>{{ total }}</span>
                    </Link>
                </TransitionGroup>
            </div>
            <div class="portal-surface">
                <div class="portal-panel-heading">
                    <h2>Vencen en 30 días</h2>
                </div>
                <EmptyState
                    v-if="!expiring.warranties.length && !expiring.plans.length"
                    title="Sin vencimientos próximos"
                    :icon="CalendarCheck"
                />
                <TransitionGroup
                    name="portal-list"
                    tag="ul"
                    class="portal-dashboard-list text-sm"
                >
                    <li
                        v-for="w in expiring.warranties"
                        :key="`w-${w.folio}`"
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <span>Garantía {{ w.folio }} · {{ w.customer }}</span
                        ><span class="text-muted-foreground">{{
                            shortDate(w.ends_at)
                        }}</span>
                    </li>
                    <li
                        v-for="p in expiring.plans"
                        :key="`p-${p.folio}`"
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <span>Póliza {{ p.folio }} · {{ p.customer }}</span
                        ><span class="text-muted-foreground">{{
                            shortDate(p.ends_at)
                        }}</span>
                    </li>
                </TransitionGroup>
            </div>
        </div>
    </section>
</template>
