<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { alert } from '@/portal/alert';
import { onMounted, ref } from 'vue';
import { useTicketPrinting } from '@/composables/useTicketPrinting';
import { pos, sales } from '@/routes/admin';
import { cancel, ticket, escpos } from '@/routes/admin/sales';
import { edit } from '@/routes/admin/quotes';
import { pdf } from '@/routes/admin/warranties';
import type { SaleRecord } from '@/types/pos';
import { cents, dateTime, money } from '@/types/pos';
const props = defineProps<{
    sale: SaleRecord;
    methods: Record<string, string>;
    canCancel: boolean;
    autoPrint: boolean;
    justCharged: boolean;
    cashDrawerEnabled: boolean;
}>();
const { printTicket, printing } = useTicketPrinting();
onMounted(() => {
    const noticeKey = `pos-charge-notified:${props.sale.id}`;
    if (props.justCharged && !sessionStorage.getItem(noticeKey)) {
        sessionStorage.setItem(noticeKey, '1');
        const change = props.sale.payments.reduce(
            (sum, payment) => sum + cents(payment.change),
            0,
        );
        void alert.success('Cobro exitoso', {
            text: props.sale.folio,
            sound: 'charge',
            duration: change ? undefined : 4000,
            facts: [
                { label: 'Total cobrado', value: money(props.sale.total) },
                {
                    label: 'Cambio',
                    value: money(change / 100),
                    prominent: true,
                },
            ],
            buttons: [
                {
                    id: 'new',
                    label: 'Nueva venta',
                    run: () => router.visit(pos.url()),
                },
                {
                    id: 'print',
                    label: 'Reimprimir ticket',
                    keepOpen: true,
                    run: () =>
                        printTicket(
                            ticket.url(props.sale.id),
                            escpos.url(props.sale.id),
                        ),
                },
            ],
        });
    }
    const key = `ticket-auto-printed:${props.sale.id}`;
    if (props.autoPrint && !sessionStorage.getItem(key)) {
        sessionStorage.setItem(key, '1');
        void printTicket(
            ticket.url(props.sale.id),
            escpos.url(props.sale.id),
            props.cashDrawerEnabled &&
                props.sale.payments.some(
                    (p) => p.method === 'cash' && Number(p.amount) > 0,
                ),
        );
    }
});
const cancelling = ref(false);
const form = useForm({ cancel_reason: '' });
</script>
<template>
    <Head :title="sale.folio" />
    <section class="min-w-0 space-y-5 p-4 lg:p-6">
        <header class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <Link
                    :href="sales.url()"
                    class="text-sm text-muted-foreground underline"
                    >← Ventas</Link
                >
                <h1 class="mt-1 text-2xl font-semibold">{{ sale.folio }}</h1>
                <p
                    v-if="sale.offline_ref"
                    class="text-sm text-muted-foreground"
                >
                    Registrada sin conexión · {{ sale.offline_ref }}
                </p>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ dateTime(sale.created_at) }} · {{ sale.user.name }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    variant="outline"
                    :disabled="printing"
                    @click="
                        printTicket(ticket.url(sale.id), escpos.url(sale.id))
                    "
                    >{{
                        printing ? 'Preparando ticket…' : 'Imprimir ticket'
                    }}</Button
                ><Button as-child
                    ><Link :href="pos.url()">Nueva venta</Link></Button
                >
            </div>
        </header>
        <div
            class="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3 text-sm"
        >
            <p class="font-medium">
                {{
                    sale.status === 'completed'
                        ? 'Venta cobrada'
                        : 'Venta cancelada'
                }}
                · {{ sale.customer.name }}
            </p>
            <p v-if="sale.quote">
                Desde
                <Link :href="edit.url(sale.quote.id)" class="underline">{{
                    sale.quote.folio
                }}</Link>
            </p>
        </div>
        <div
            v-if="sale.status === 'cancelled'"
            role="status"
            class="rounded-lg border border-destructive p-4 text-sm"
        >
            <p class="font-semibold">
                Cancelada el {{ dateTime(sale.cancelled_at!) }}
            </p>
            <p>{{ sale.cancel_reason }}</p>
        </div>
        <div class="grid min-w-0 gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
            <div class="min-w-0 space-y-5">
                <div class="rounded-xl border">
                    <h2 class="border-b p-4 font-semibold">Partidas</h2>
                    <article
                        v-for="(item, index) in sale.items"
                        :key="index"
                        class="space-y-2 border-b p-4 last:border-0"
                    >
                        <div class="flex justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-medium">
                                    {{ item.description }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        [item.sku, item.brand, item.model]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}
                                </p>
                            </div>
                            <p class="shrink-0 font-semibold tabular-nums">
                                {{ money(item.total) }}
                            </p>
                        </div>
                        <p class="text-sm text-muted-foreground">
                            {{ item.quantity }} ×
                            {{ money(item.unit_price) }} con IVA · Garantía:
                            {{ item.warranty || 'Consulta la póliza' }}
                        </p>
                        <p
                            v-if="item.serials?.filter(Boolean).length"
                            class="text-sm break-words"
                        >
                            Series:
                            {{ item.serials.filter(Boolean).join(', ') }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Base {{ money(item.base) }} · IVA
                            {{ money(item.tax) }}
                        </p>
                    </article>
                </div>
                <div v-if="sale.warranty" class="rounded-xl border">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 border-b p-4"
                    >
                        <h2 class="font-semibold">
                            Garantía {{ sale.warranty.folio }}
                        </h2>
                        <a
                            :href="pdf.url(sale.warranty.id)"
                            target="_blank"
                            rel="noopener"
                            class="text-sm underline"
                            >Descargar PDF</a
                        >
                    </div>
                    <p
                        v-if="sale.warranty.status === 'void'"
                        class="p-4 text-sm text-destructive"
                    >
                        Garantía anulada por cancelación de venta.
                    </p>
                    <ul v-else>
                        <li
                            v-for="item in sale.warranty.items"
                            :key="item.id"
                            class="space-y-1 border-b px-4 py-3 text-sm last:border-0"
                        >
                            <p>{{ item.description }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ item.serial || 'Sin serie' }} ·
                                {{ item.months }} meses · Vence
                                {{ item.ends_at }} ·
                                {{ item.active ? 'Vigente' : 'Vencida' }}
                            </p>
                        </li>
                    </ul>
                </div>
                <p v-if="sale.notes" class="text-sm whitespace-pre-wrap">
                    {{ sale.notes }}
                </p>
            </div>
            <aside class="space-y-5">
                <div class="space-y-3 rounded-xl border p-4">
                    <h2 class="font-semibold">Resumen de cobro</h2>
                    <dl class="space-y-2 text-sm tabular-nums">
                        <div class="flex justify-between">
                            <dt>Subtotal</dt>
                            <dd>{{ money(sale.subtotal) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt>IVA 16 %</dt>
                            <dd>{{ money(sale.tax) }}</dd>
                        </div>
                        <div class="flex justify-between text-muted-foreground">
                            <dt>Descuento general incluido</dt>
                            <dd>{{ money(sale.discount) }}</dd>
                        </div>
                        <div
                            class="flex justify-between border-t pt-3 text-2xl font-semibold"
                        >
                            <dt>Total</dt>
                            <dd>{{ money(sale.total) }}</dd>
                        </div>
                    </dl>
                    <div
                        v-for="(payment, index) in sale.payments"
                        :key="index"
                        class="space-y-1 border-t pt-3 text-sm"
                    >
                        <div class="flex justify-between gap-2 font-medium">
                            <p>{{ methods[payment.method] }}</p>
                            <p class="tabular-nums">
                                {{ money(payment.amount) }}
                            </p>
                        </div>
                        <template v-if="payment.method === 'cash'"
                            ><p class="text-muted-foreground">
                                Recibido: {{ money(payment.received) }}
                            </p>
                            <p class="text-muted-foreground">
                                Cambio: {{ money(payment.change) }}
                            </p></template
                        >
                        <p
                            v-if="payment.reference"
                            class="break-words text-muted-foreground"
                        >
                            Referencia: {{ payment.reference }}
                        </p>
                    </div>
                </div>
                <div
                    v-if="canCancel && sale.status === 'completed'"
                    class="space-y-3 rounded-xl border p-4"
                >
                    <p class="text-sm text-muted-foreground">
                        La cancelación regresa existencias, anula la garantía y
                        registra el reembolso de efectivo en tu caja.
                    </p>
                    <p
                        v-if="sale.invoice_status === 'invoiced'"
                        class="text-sm"
                    >
                        Esta venta tiene factura timbrada. Requiere cancelar
                        primero el CFDI.
                    </p>
                    <Button
                        variant="destructive"
                        class="w-full"
                        :disabled="sale.invoice_status === 'invoiced'"
                        @click="cancelling = true"
                        >Cancelar venta</Button
                    >
                </div>
            </aside>
        </div>
        <Dialog v-model:open="cancelling"
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle>Cancelar {{ sale.folio }}</DialogTitle
                    ><DialogDescription
                        >Si hay efectivo por reembolsar, debes tener tu caja
                        abierta.</DialogDescription
                    ></DialogHeader
                >
                <form
                    class="space-y-4"
                    @submit.prevent="
                        form.post(cancel.url(sale.id), {
                            preserveScroll: true,
                            onSuccess: () => (cancelling = false),
                        })
                    "
                >
                    <label class="grid gap-2 text-sm"
                        >Motivo de cancelación<Textarea
                            v-model="form.cancel_reason"
                            required
                            maxlength="255"
                    /></label>
                    <p
                        v-for="(error, key) in form.errors"
                        :key="key"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ error }}
                    </p>
                    <Button variant="destructive" :disabled="form.processing">{{
                        form.processing
                            ? 'Cancelando…'
                            : 'Confirmar cancelación'
                    }}</Button>
                </form></DialogContent
            ></Dialog
        >
    </section>
</template>
