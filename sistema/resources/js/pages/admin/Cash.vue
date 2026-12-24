<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useOfflinePos } from '@/composables/useOfflinePos';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useTicketPrinting } from '@/composables/useTicketPrinting';
import OpenCashForm from '@/components/OpenCashForm.vue';
import { cash, pos } from '@/routes/admin';
import { move, close, ticket, escpos } from '@/routes/admin/cash';
import { show } from '@/routes/admin/sales';
import type { CashSession, Pagination } from '@/types/pos';
import { dateTime, money } from '@/types/pos';
const props = defineProps<{
    session: CashSession | null;
    summary: {
        payments: Record<string, number>;
        in: number;
        out: number;
        refund: number;
        expected: number;
    } | null;
    history: Pagination<CashSession>;
    methods: Record<string, string>;
    allCash: boolean;
    inspected: {
        session: CashSession;
        summary: {
            payments: Record<string, number>;
            in: number;
            out: number;
            refund: number;
            expected: number;
        };
    } | null;
}>();
const { printTicket, printing } = useTicketPrinting();
const movement = useForm({ type: 'out', amount: '', reason: '' });
const {
    sales: pendingSales,
    offline,
    storageReady,
    refresh: refreshOutbox,
} = useOfflinePos();
async function closeSession() {
    await refreshOutbox();
    if (!storageReady.value || offline.value || pendingSales.value.length)
        return;
    closing.post(close.url(), {
        preserveScroll: true,
        onSuccess: () => closing.reset(),
    });
}
const closing = useForm({ counted_amount: '', notes: '' });
const difference = computed(
    () => Number(closing.counted_amount || 0) - (props.summary?.expected ?? 0),
);
const types: Record<string, string> = {
    in: 'Entrada',
    out: 'Salida',
    refund: 'Reembolso',
    drawer: 'Cajón',
};
</script>
<template>
    <Head title="Caja" />
    <section class="min-w-0 space-y-5 p-4 lg:p-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold">Mi caja</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        session
                            ? `Abierta el ${dateTime(session.opened_at)}`
                            : 'No tienes una caja abierta.'
                    }}
                </p>
            </div>
            <Button as-child
                ><Link :href="pos.url()">Punto de venta</Link></Button
            >
        </header>
        <div v-if="inspected" class="space-y-4 rounded-xl border p-4">
            <div class="flex flex-wrap justify-between gap-2">
                <h2 class="font-semibold">
                    Caja #{{ inspected.session.id }} ·
                    {{ inspected.session.user?.name }}
                </h2>
                <Link :href="cash.url()" class="text-sm underline"
                    >Cerrar consulta</Link
                >
            </div>
            <p class="text-sm text-muted-foreground">
                {{ dateTime(inspected.session.opened_at) }} ·
                {{
                    inspected.session.closed_at
                        ? `Cerrada el ${dateTime(inspected.session.closed_at)}`
                        : 'Abierta'
                }}
            </p>
            <dl
                class="grid grid-cols-2 gap-4 text-sm tabular-nums lg:grid-cols-4"
            >
                <div>
                    <dt class="text-muted-foreground">Fondo inicial</dt>
                    <dd>{{ money(inspected.session.opening_amount) }}</dd>
                </div>
                <div v-for="(label, key) in methods" :key="key">
                    <dt class="text-muted-foreground">{{ label }}</dt>
                    <dd>{{ money(inspected.summary.payments[key]) }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        Entradas / salidas / reembolsos
                    </dt>
                    <dd>
                        {{ money(inspected.summary.in) }} /
                        {{ money(inspected.summary.out) }} /
                        {{ money(inspected.summary.refund) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Efectivo esperado</dt>
                    <dd>
                        {{
                            money(
                                inspected.session.expected_amount ??
                                    inspected.summary.expected,
                            )
                        }}
                    </dd>
                </div>
                <div v-if="inspected.session.closed_at">
                    <dt class="text-muted-foreground">Contado / diferencia</dt>
                    <dd>
                        {{ money(inspected.session.counted_amount) }} /
                        {{ money(inspected.session.difference) }}
                    </dd>
                </div>
            </dl>
            <ul
                v-if="inspected.session.movements.length"
                class="divide-y text-sm"
            >
                <li
                    v-for="item in inspected.session.movements"
                    :key="item.id"
                    class="flex justify-between gap-3 py-2"
                >
                    <span>{{ types[item.type] }} · {{ item.reason }}</span
                    ><span class="tabular-nums">{{ money(item.amount) }}</span>
                </li>
            </ul>
            <p
                v-if="inspected.session.notes"
                class="text-sm whitespace-pre-wrap"
            >
                {{ inspected.session.notes }}
            </p>
        </div>
        <OpenCashForm v-if="!session" />
        <template v-if="session && summary">
            <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
                <div class="min-w-0 space-y-5">
                    <div class="space-y-4 rounded-xl border p-4">
                        <div class="flex justify-between gap-3">
                            <div>
                                <p class="text-sm text-muted-foreground">
                                    Efectivo esperado
                                </p>
                                <p
                                    class="mt-1 text-3xl font-semibold tabular-nums"
                                >
                                    {{ money(summary.expected) }}
                                </p>
                            </div>
                            <div class="text-right">
                                <p class="text-sm text-muted-foreground">
                                    Fondo inicial
                                </p>
                                <p class="mt-1 font-semibold tabular-nums">
                                    {{ money(session.opening_amount) }}
                                </p>
                            </div>
                        </div>
                        <div class="border-t pt-3">
                            <h2 class="mb-3 text-sm font-semibold">
                                Ventas por forma de pago
                            </h2>
                            <dl class="grid grid-cols-2 gap-4 sm:grid-cols-3">
                                <div v-for="(label, key) in methods" :key="key">
                                    <dt class="text-xs text-muted-foreground">
                                        {{ label }}
                                    </dt>
                                    <dd class="mt-1 font-medium tabular-nums">
                                        {{ money(summary.payments[key]) }}
                                    </dd>
                                </div>
                            </dl>
                        </div>
                        <dl
                            class="grid grid-cols-3 gap-3 border-t pt-3 text-sm"
                        >
                            <div>
                                <dt class="text-muted-foreground">Entradas</dt>
                                <dd class="mt-1 tabular-nums">
                                    + {{ money(summary.in) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Salidas</dt>
                                <dd class="mt-1 tabular-nums">
                                    − {{ money(summary.out) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Reembolsos
                                </dt>
                                <dd class="mt-1 tabular-nums">
                                    − {{ money(summary.refund) }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                    <form
                        class="space-y-3 rounded-xl border p-4"
                        @submit.prevent="
                            movement.post(move.url(), {
                                preserveScroll: true,
                                onSuccess: () => movement.reset(),
                            })
                        "
                    >
                        <h2 class="font-semibold">
                            Registrar entrada o salida
                        </h2>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="grid gap-1 text-sm"
                                >Movimiento<select
                                    v-model="movement.type"
                                    class="h-9 rounded-md border bg-background px-2"
                                >
                                    <option value="in">Entrada</option>
                                    <option value="out">Salida</option>
                                </select></label
                            ><label class="grid gap-1 text-sm"
                                >Importe (MXN)<Input
                                    v-model="movement.amount"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    required
                            /></label>
                        </div>
                        <label class="grid gap-1 text-sm"
                            >Motivo<Input
                                v-model="movement.reason"
                                maxlength="255"
                                required
                        /></label>
                        <p
                            v-for="(error, key) in movement.errors"
                            :key="key"
                            role="alert"
                            class="text-sm text-destructive"
                        >
                            {{ error }}
                        </p>
                        <Button
                            variant="outline"
                            :disabled="movement.processing"
                            >Registrar movimiento</Button
                        >
                    </form>
                    <div class="rounded-xl border">
                        <h2 class="border-b p-4 font-semibold">
                            Movimientos de esta caja
                        </h2>
                        <p
                            v-if="!session.movements.length"
                            class="p-4 text-sm text-muted-foreground"
                        >
                            Todavía no hay entradas, salidas ni reembolsos.
                        </p>
                        <ul>
                            <li
                                v-for="item in session.movements"
                                :key="item.id"
                                class="space-y-1 border-b p-3 text-sm last:border-0"
                            >
                                <div class="flex justify-between gap-2">
                                    <p class="font-medium">
                                        {{ types[item.type] }} ·
                                        {{ item.reason }}
                                    </p>
                                    <p class="shrink-0 tabular-nums">
                                        {{ money(item.amount) }}
                                    </p>
                                </div>
                                <p class="text-xs text-muted-foreground">
                                    {{ dateTime(item.created_at) }}
                                    <Link
                                        v-if="item.sale_id"
                                        :href="show.url(item.sale_id)"
                                        class="underline"
                                        >Ver venta</Link
                                    >
                                </p>
                            </li>
                        </ul>
                    </div>
                </div>
                <form
                    class="h-fit space-y-4 rounded-xl border p-4"
                    @submit.prevent="closeSession"
                >
                    <div>
                        <h2 class="font-semibold">Corte de caja</h2>
                        <p
                            v-if="pendingSales.length"
                            role="status"
                            class="text-sm text-destructive"
                        >
                            Sube las {{ pendingSales.length }} ventas pendientes
                            antes del corte
                        </p>
                        <p v-if="offline" role="status">
                            Conéctate para cerrar la caja.
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Cuenta el efectivo físico antes de cerrar.
                        </p>
                    </div>
                    <label class="grid gap-2 text-sm"
                        >Efectivo contado (MXN)<Input
                            v-model="closing.counted_amount"
                            type="number"
                            min="0"
                            step="0.01"
                            required
                    /></label>
                    <dl class="space-y-2 text-sm tabular-nums">
                        <div class="flex justify-between">
                            <dt>Esperado</dt>
                            <dd>{{ money(summary.expected) }}</dd>
                        </div>
                        <div class="flex justify-between font-semibold">
                            <dt>Diferencia</dt>
                            <dd>
                                {{
                                    closing.counted_amount === ''
                                        ? '—'
                                        : money(difference)
                                }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="closing.counted_amount !== ''"
                        role="status"
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            difference === 0
                                ? 'El efectivo cuadra.'
                                : difference < 0
                                  ? 'Hay un faltante de efectivo.'
                                  : 'Hay un sobrante de efectivo.'
                        }}
                    </p>
                    <label class="grid gap-2 text-sm"
                        >Notas del corte<Textarea
                            v-model="closing.notes"
                            rows="3"
                            maxlength="2000"
                    /></label>
                    <p
                        v-for="(error, key) in closing.errors"
                        :key="key"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ error }}
                    </p>
                    <Button
                        class="w-full"
                        :disabled="
                            closing.processing ||
                            !storageReady ||
                            offline ||
                            pendingSales.length > 0
                        "
                        >{{
                            closing.processing
                                ? 'Guardando…'
                                : 'Guardar corte y cerrar caja'
                        }}</Button
                    >
                </form>
            </div>
        </template>
        <div class="rounded-xl border">
            <h2 class="border-b p-4 font-semibold">
                {{
                    allCash
                        ? 'Cajas y cortes de todos los vendedores'
                        : 'Mis cajas y cortes'
                }}
            </h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-muted-foreground">
                        <tr>
                            <th class="p-3">Apertura / cierre</th>
                            <th class="p-3">Vendedor</th>
                            <th class="p-3 text-right">Esperado</th>
                            <th class="p-3 text-right">Contado</th>
                            <th class="p-3 text-right">Diferencia</th>
                            <th class="p-3">Ticket</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in history.data"
                            :key="item.id"
                            class="border-t"
                        >
                            <td class="p-3">
                                <p class="whitespace-nowrap">
                                    <Link
                                        :href="
                                            cash.url({
                                                query: { session: item.id },
                                            })
                                        "
                                        class="underline"
                                        >{{ dateTime(item.opened_at) }}</Link
                                    >
                                </p>
                                <p
                                    class="mt-1 text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    {{
                                        item.closed_at
                                            ? dateTime(item.closed_at)
                                            : 'Abierta'
                                    }}
                                </p>
                                <p v-if="item.notes" class="mt-1 text-xs">
                                    {{ item.notes }}
                                </p>
                            </td>
                            <td class="p-3">{{ item.user?.name }}</td>
                            <td class="p-3 text-right tabular-nums">
                                {{
                                    item.expected_amount === null
                                        ? '—'
                                        : money(item.expected_amount)
                                }}
                            </td>
                            <td class="p-3 text-right tabular-nums">
                                {{
                                    item.counted_amount === null
                                        ? '—'
                                        : money(item.counted_amount)
                                }}
                            </td>
                            <td class="p-3 text-right tabular-nums">
                                {{
                                    item.difference === null
                                        ? '—'
                                        : money(item.difference)
                                }}
                            </td>
                            <td class="p-3">
                                <Button
                                    v-if="item.closed_at"
                                    variant="outline"
                                    size="sm"
                                    :disabled="printing"
                                    @click="
                                        printTicket(
                                            ticket.url(item.id),
                                            escpos.url(item.id),
                                        )
                                    "
                                    >Imprimir corte</Button
                                >
                            </td>
                        </tr>
                        <tr v-if="!history.data.length">
                            <td
                                colspan="6"
                                class="p-6 text-center text-muted-foreground"
                            >
                                Aún no hay cortes de caja.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <nav
            class="flex items-center justify-between gap-3 text-sm"
            aria-label="Páginas de cortes"
        >
            <Link
                v-if="history.prev_page_url"
                :href="history.prev_page_url"
                class="underline"
                >Anterior</Link
            ><span
                >Página {{ history.current_page }} de
                {{ history.last_page }}</span
            ><Link
                v-if="history.next_page_url"
                :href="history.next_page_url"
                class="underline"
                >Siguiente</Link
            >
        </nav>
    </section>
</template>
