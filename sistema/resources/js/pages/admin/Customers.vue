<script setup lang="ts">
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import {
    customers as customersRoute,
    quotes as quotesRoute,
} from '@/routes/admin';
import { show } from '@/routes/admin/customers';
import CustomerForm from '@/components/CustomerForm.vue';
import RecordDetails from '@/components/portal/modal/RecordDetails.vue';
import PageHeader from '@/components/portal/PageHeader.vue';
import { customerAddress } from '@/lib/customers';
import { useModal, useModalRoute } from '@/composables/useModal';
import type { ModalOptions } from '@/composables/useModal';
import { modalData } from '@/composables/useModalForm';
import { useCrudList } from '@/composables/useCrudList';
import { create as createQuote } from '@/routes/admin/quotes';
import type { PickedCustomer, SatCatalogs } from '@/lib/customers';

const props = defineProps<{
    customers: {
        data: (PickedCustomer & { quotes_count: number })[];
        total: number;
        last_page: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: { search?: string; kind?: string };
    sat: SatCatalogs;
}>();

const search = ref(props.filters.search ?? '');
const kind = ref(props.filters.kind ?? '');
const { open } = useModal();
const { refresh, changed } = useCrudList(['customers']);

function customerForm(id?: number): ModalOptions {
    return {
        title: id ? 'Editar cliente' : 'Nuevo cliente',
        size: 'large',
        query: id ? { editar: id } : { nuevo: 1 },
        component: CustomerForm,
        props: { sat: props.sat },
        load: id
            ? async () => ({ customer: await modalData(show.url(id)) })
            : undefined,
        onSaved: ({ id }) => void refresh(id, 'Cliente guardado.'),
    };
}
function customerDetails(id: number): ModalOptions {
    return {
        title: 'Detalle de cliente',
        size: 'large',
        query: { ver: id },
        component: RecordDetails,
        load: async () => {
            const data = (await modalData(show.url(id))) as PickedCustomer & {
                quotes_count: number;
            };
            return {
                fields: [
                    { label: 'Nombre', value: data.name },
                    { label: 'WhatsApp', value: data.phone },
                    { label: 'Empresa', value: data.company },
                    { label: 'Puesto', value: data.position },
                    { label: 'Correo', value: data.email },
                    { label: 'RFC', value: data.rfc },
                    { label: 'Razón social', value: data.legal_name },
                    { label: 'CP fiscal', value: data.tax_zip },
                    {
                        label: 'Régimen fiscal',
                        value: props.sat.regimes[data.tax_regime ?? '']?.name,
                    },
                    {
                        label: 'Uso de CFDI',
                        value: props.sat.cfdiUses[data.cfdi_use ?? ''],
                    },
                    { label: 'Dirección', value: customerAddress(data) },
                    { label: 'Notas', value: data.notes },
                    { label: 'Cotizaciones', value: data.quotes_count },
                ],
            };
        },
    };
}
/* La cotización se arma en su propia página, no en un modal. */
const newQuoteUrl = (id: number) =>
    createQuote.url({ query: { customer_id: id } });
useModalRoute((query) => {
    if (query.get('nuevo') === '1') return customerForm();
    const id = Number(
        query.get('editar') ?? query.get('ver') ?? query.get('cotizar'),
    );
    if (!Number.isInteger(id) || id < 1) return;
    if (query.has('editar')) return customerForm(id);
    if (query.has('ver')) return customerDetails(id);
    router.visit(newQuoteUrl(id));
});

function apply() {
    router.get(
        customersRoute.url(),
        { search: search.value, kind: kind.value },
        { preserveState: true, replace: true },
    );
}
</script>

<template>
    <Head title="Clientes" />
    <section class="portal-pilot space-y-5">
        <PageHeader
            title="Clientes"
            :description="customers.total.toLocaleString('es-MX') + ' clientes'"
        >
            <template #actions>
                <Button
                    class="portal-primary"
                    @click="open(customerForm(), $event)"
                    >Nuevo cliente</Button
                >
            </template>
        </PageHeader>
        <div class="portal-surface flex flex-wrap items-center gap-2 p-3">
            <Input
                aria-label="Nombre, empresa, RFC o WhatsApp"
                v-model="search"
                placeholder="Nombre, empresa, RFC o WhatsApp"
                class="w-64 rounded-md border px-3 py-2"
                @keyup.enter="apply"
            />
            <select
                v-model="kind"
                aria-label="Tipo de cliente"
                class="h-10 rounded-md border bg-background px-3 text-sm"
                @change="apply"
            >
                <option value="">Todos los tipos</option>
                <option value="mostrador">Mostrador</option>
                <option value="registrado">Cliente con datos</option>
            </select>
            <Button
                variant="outline"
                class="rounded border px-3 py-2"
                @click="apply"
            >
                Buscar
            </Button>
        </div>

        <div class="portal-surface portal-table overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-muted">
                    <tr>
                        <th class="p-3">Cliente</th>
                        <th class="p-3">Contacto</th>
                        <th class="p-3">RFC</th>
                        <th class="p-3">Tipo</th>
                        <th class="p-3">Teléfono</th>
                        <th class="p-3 text-right">Cotizaciones</th>
                        <th class="p-3"></th>
                    </tr>
                </thead>
                <TransitionGroup name="portal-record" tag="tbody">
                    <tr
                        v-for="c in customers.data"
                        :key="c.id"
                        class="portal-crud-row"
                        :class="{ 'portal-record-updated': changed === c.id }"
                    >
                        <td class="p-3 font-semibold">
                            {{ c.company || c.legal_name || c.name }}
                        </td>
                        <td class="p-3">
                            {{ c.name
                            }}<small
                                v-if="c.position"
                                class="block text-muted-foreground"
                                >{{ c.position }}</small
                            >
                        </td>
                        <td class="p-3">{{ c.rfc }}</td>
                        <td class="p-3">
                            <span class="rounded bg-muted px-2 py-1 text-xs">{{
                                c.kind === 'registrado'
                                    ? 'Cliente con datos'
                                    : 'Mostrador'
                            }}</span>
                        </td>
                        <td class="p-3">
                            <a
                                v-if="c.phone"
                                :href="`https://wa.me/52${c.phone}`"
                                target="_blank"
                                class="underline"
                                >{{ c.phone }}</a
                            >
                        </td>
                        <td class="p-3 text-right tabular-nums">
                            <Link
                                :href="
                                    quotesRoute.url({
                                        query: {
                                            search: c.phone ?? c.name,
                                            mine: 0,
                                        },
                                    })
                                "
                                class="underline"
                                >{{ c.quotes_count }}</Link
                            >
                        </td>
                        <td class="portal-row-actions">
                            <Button
                                variant="ghost"
                                @click="open(customerDetails(c.id), $event)"
                                >Ver</Button
                            >
                            <Button
                                variant="outline"
                                @click="open(customerForm(c.id), $event)"
                                >Editar</Button
                            >
                            <Button variant="ghost" as-child>
                                <Link :href="newQuoteUrl(c.id)">Cotizar</Link>
                            </Button>
                        </td>
                    </tr>
                    <tr v-if="!customers.data.length" key="empty">
                        <td
                            colspan="7"
                            class="p-6 text-center text-muted-foreground"
                        >
                            Sin clientes todavía.
                        </td>
                    </tr>
                </TransitionGroup>
            </table>
        </div>
        <div v-if="customers.last_page > 1" class="mt-4 flex flex-wrap gap-1">
            <template v-for="link in customers.links" :key="link.label">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    class="rounded border px-3 py-1 text-sm"
                    :class="{
                        'bg-primary text-primary-foreground': link.active,
                    }"
                    ><span v-html="link.label"
                /></Link>
            </template>
        </div>
    </section>
</template>
