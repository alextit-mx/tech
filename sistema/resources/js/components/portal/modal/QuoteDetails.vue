<script setup lang="ts">
import { useModalEntry } from '@/composables/useModal';
import RecordDetails from './RecordDetails.vue';

const props = defineProps<{
    quote: {
        folio: string;
        status: string;
        display_status: string;
        source: string;
        build_name: string | null;
        valid_until: string;
        total: string;
        notes: string | null;
        internal_notes: string | null;
        user?: { name: string };
        items: {
            id: number;
            description: string;
            quantity: number;
            unit_price: string | null;
            line_total: string | null;
        }[];
    };
    customer: { name: string } | null;
    statuses: Record<string, string>;
    sources: Record<string, string>;
}>();
const { entry } = useModalEntry();
if (entry) entry.title = `Detalle · ${props.quote.folio}`;
const money = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});
</script>

<template>
    <RecordDetails
        :fields="[
            { label: 'Cliente', value: customer?.name },
            { label: 'Vendedor', value: quote.user?.name },
            {
                label: 'Estado',
                value: statuses[quote.display_status] ?? 'Vencida',
            },
            { label: 'Origen', value: sources[quote.source] },
            { label: 'Vigente hasta', value: quote.valid_until?.slice(0, 10) },
            {
                label: 'Total con IVA',
                value: money.format(Number(quote.total)),
            },
            ...(quote.build_name
                ? [{ label: 'Equipo', value: quote.build_name }]
                : []),
            ...(quote.notes
                ? [{ label: 'Notas para el cliente', value: quote.notes }]
                : []),
            ...(quote.internal_notes
                ? [{ label: 'Notas internas', value: quote.internal_notes }]
                : []),
        ]"
    />
    <div class="portal-surface portal-table mt-4 overflow-auto">
        <table class="w-full text-left text-sm">
            <thead>
                <tr>
                    <th scope="col">Partida</th>
                    <th scope="col">Cantidad</th>
                    <th scope="col" class="text-right">Importe</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="item in quote.items" :key="item.id">
                    <td>{{ item.description }}</td>
                    <td>{{ item.quantity }}</td>
                    <td class="text-right">
                        {{
                            item.line_total === null
                                ? 'Por confirmar'
                                : money.format(Number(item.line_total))
                        }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
