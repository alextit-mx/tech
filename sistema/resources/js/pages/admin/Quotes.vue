<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Ban,
    Download,
    ExternalLink,
    Eye,
    FileText,
    Link2,
    MessageCircle,
    Pencil,
    Plus,
    Search,
    Share2,
} from '@lucide/vue';
import { reactive, ref } from 'vue';
import EmptyState from '@/components/portal/EmptyState.vue';
import FilterBar from '@/components/portal/FilterBar.vue';
import PageHeader from '@/components/portal/PageHeader.vue';
import ConfirmModal from '@/components/portal/modal/ConfirmModal.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { quotes as quoteIndex } from '@/routes/admin';
import {
    create as createQuote,
    edit as editQuote,
    pdf as quotePdf,
    status as quoteStatus,
    take as takeQuote,
} from '@/routes/admin/quotes';
import { useModal, useModalRoute } from '@/composables/useModal';
import { useCrudList } from '@/composables/useCrudList';
import { firstError, http } from '@/lib/http';
import { notify } from '@/portal/notify';
import { show as showSale } from '@/routes/admin/sales';

type QuoteRow = {
    id: number;
    folio: string;
    build_name: string | null;
    source: string;
    total: string | number;
    display_status: string;
    payment_status?: 'pending' | 'paid' | 'rejected' | 'review' | null;
    created_at: string;
    user_id: number | null;
    user?: { name: string };
    customer?: { name: string; phone: string | null };
    sales?: { id: number; folio: string }[];
    status: string;
    links?: { public: string; whatsapp: string | null };
};

const props = defineProps<{
    quotes: {
        data: QuoteRow[];
        total: number;
        last_page: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: {
        search?: string;
        status?: string;
        source?: string;
        new?: string;
        mine: boolean;
    };
    statuses: Record<string, string>;
    sources: Record<string, string>;
    newCount: number;
}>();
const f = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
    source: props.filters.source ?? '',
    mine: props.filters.mine,
    new: props.filters.new === '1',
});
const loading = ref(false);
// Pago en línea (Mercado Pago) desde el enlace de la cotización.
const paymentLabels: Record<string, string> = {
    pending: 'Pago en proceso',
    paid: 'Pagada en línea',
    rejected: 'Pago rechazado',
    review: 'Pago por revisar',
};
const money = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});
const date = new Intl.DateTimeFormat('es-MX', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

function apply() {
    router.get(
        quoteIndex.url(),
        {
            search: f.search,
            status: f.status,
            source: f.source,
            mine: f.mine ? 1 : 0,
            new: f.new ? 1 : '',
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => {
                loading.value = true;
            },
            onFinish: () => {
                loading.value = false;
            },
        },
    );
}

function clearFilters() {
    Object.assign(f, {
        search: '',
        status: '',
        source: '',
        mine: false,
        new: false,
    });
    apply();
}

const { open } = useModal();
const { refresh, changed } = useCrudList(['quotes', 'newCount']);

/* La cotización se arma y edita en su propia página. Enlaces viejos (?nuevo, ?editar, ?ver) llevan ahí. */
useModalRoute((query): undefined => {
    if (query.get('nuevo') === '1') {
        const customer = Number(query.get('customer_id')) || undefined;
        router.visit(
            createQuote.url({
                query: customer ? { customer_id: customer } : {},
            }),
            { replace: true },
        );
        return undefined;
    }
    const id = Number(query.get('editar') ?? query.get('ver'));
    if (Number.isInteger(id) && id > 0)
        router.visit(editQuote.url(id), { replace: true });
    return undefined;
});

async function take(id: number) {
    const response = await http('POST', takeQuote.url(id));
    if (!response.ok || !response.data) {
        notify.error(firstError(response.data));
        return;
    }
    router.visit(editQuote.url(id));
}

/* ---------------- Acciones por fila ---------------- */
const canNativeShare =
    typeof navigator !== 'undefined' && typeof navigator.share === 'function';

const cancellable = (q: QuoteRow) =>
    q.status !== 'cancelled' && !(q.sales?.length ?? 0);

async function markSent(q: QuoteRow) {
    if (q.status !== 'draft') return;
    const result = await http('PATCH', quoteStatus.url(q.id), {
        status: 'sent',
    });
    if (result.ok) void refresh(q.id);
}

async function copyLink(q: QuoteRow) {
    if (!q.links) return;
    try {
        await navigator.clipboard.writeText(q.links.public);
        notify.success(`Enlace de ${q.folio} copiado.`);
        void markSent(q);
    } catch {
        notify.error('No se pudo copiar. Abre "Ver como cliente" y copia la dirección.');
    }
}

async function shareNative(q: QuoteRow) {
    if (!q.links) return;
    try {
        await navigator.share({
            title: `Cotización ${q.folio}`,
            text: `Tu cotización ${q.folio} de Tech Computer`,
            url: q.links.public,
        });
        void markSent(q);
    } catch {
        /* El usuario cerró el menú de compartir. */
    }
}

function cancel(q: QuoteRow, event: Event) {
    open(
        {
            title: `¿Cancelar la cotización ${q.folio}?`,
            description: `${q.customer?.name ?? 'Sin cliente'} · ${money.format(Number(q.total))}. Quedará marcada como cancelada; podrás reactivarla desde su página cambiando el estado.`,
            component: ConfirmModal,
            size: 'small',
            props: {
                label: 'Cancelar cotización',
                danger: true,
                action: () =>
                    http('PATCH', quoteStatus.url(q.id), {
                        status: 'cancelled',
                    }),
            },
            onSaved: () => void refresh(q.id, `Cotización ${q.folio} cancelada.`),
        },
        event,
    );
}
</script>

<template>
    <Head title="Cotizaciones" />
    <section class="portal-pilot portal-quotes">
        <PageHeader
            title="Cotizaciones"
            :description="`${quotes.total.toLocaleString('es-MX')} ${quotes.total === 1 ? 'cotización' : 'cotizaciones'}`"
        >
            <template #actions>
                <Button class="portal-primary" as-child>
                    <Link :href="createQuote.url()">
                        <Plus aria-hidden="true" /> Nueva cotización
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <form @submit.prevent="apply">
            <FilterBar label="Filtrar cotizaciones">
                <div class="portal-filter-search relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        v-model="f.search"
                        name="search"
                        aria-label="Buscar por folio, cliente, teléfono o equipo"
                        placeholder="Folio, cliente, teléfono o equipo…"
                        class="pl-9"
                        autocomplete="off"
                    />
                </div>
                <select
                    v-model="f.status"
                    name="status"
                    aria-label="Estado"
                    class="border"
                    @change="apply"
                >
                    <option value="">Todos los estados</option>
                    <option
                        v-for="(label, key) in statuses"
                        :key="key"
                        :value="key"
                    >
                        {{ label }}
                    </option>
                </select>
                <select
                    v-model="f.source"
                    name="source"
                    aria-label="Origen"
                    class="border"
                    @change="apply"
                >
                    <option value="">Todos los orígenes</option>
                    <option
                        v-for="(label, key) in sources"
                        :key="key"
                        :value="key"
                    >
                        {{ label }}
                    </option>
                </select>
                <Button variant="outline" type="submit">Buscar</Button>
                <template #chips>
                    <label class="portal-chip"
                        ><input
                            v-model="f.mine"
                            type="checkbox"
                            @change="apply"
                        />
                        Solo las mías</label
                    >
                    <label class="portal-chip"
                        ><input
                            v-model="f.new"
                            type="checkbox"
                            @change="apply"
                        />
                        Nuevas sin atender <span>{{ newCount }}</span></label
                    >
                </template>
            </FilterBar>
        </form>

        <div class="relative" :aria-busy="loading">
            <p v-if="loading" class="sr-only" role="status">
                Cargando cotizaciones…
            </p>
            <div
                v-if="loading && quotes.data.length"
                class="portal-table-progress portal-skeleton"
                aria-hidden="true"
            />
            <div
                v-if="quotes.data.length"
                class="portal-surface portal-table"
                :class="{ 'opacity-60': loading }"
            >
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th scope="col">Folio</th>
                            <th scope="col">Cliente</th>
                            <th scope="col" class="portal-quote-wide">
                                Vendedor
                            </th>
                            <th scope="col" class="portal-quote-wide">
                                Origen
                            </th>
                            <th scope="col" class="text-right">Total</th>
                            <th scope="col">Estado</th>
                            <th scope="col" class="portal-quote-wide">Fecha</th>
                            <th scope="col">
                                <span class="sr-only">Acciones</span>
                            </th>
                        </tr>
                    </thead>
                    <TransitionGroup name="portal-list" tag="tbody">
                        <tr
                            v-for="q in quotes.data"
                            :key="q.id"
                            class="portal-crud-row"
                            :class="{
                                'portal-record-updated': changed === q.id,
                            }"
                        >
                            <td>
                                <Link
                                    :href="editQuote.url(q.id)"
                                    class="portal-quote-link font-semibold"
                                >
                                    {{ q.folio }}
                                </Link>
                                <span
                                    v-if="q.build_name"
                                    class="block text-xs text-muted-foreground"
                                    >{{ q.build_name }}</span
                                >
                                <span
                                    class="portal-quote-compact text-xs text-muted-foreground"
                                    >{{ sources[q.source] }} ·
                                    {{
                                        date.format(new Date(q.created_at))
                                    }}</span
                                >
                            </td>
                            <td>
                                <strong class="font-medium">{{
                                    q.customer?.name ?? '—'
                                }}</strong>
                                <span
                                    v-if="q.customer?.phone"
                                    class="block text-xs text-muted-foreground"
                                    >{{ q.customer.phone }}</span
                                >
                                <span
                                    v-if="q.user"
                                    class="portal-quote-compact text-xs text-muted-foreground"
                                    >{{ q.user.name }}</span
                                >
                            </td>
                            <td class="portal-quote-wide">
                                {{ q.user?.name ?? '—' }}
                            </td>
                            <td class="portal-quote-wide">
                                {{ sources[q.source] }}
                            </td>
                            <td class="text-right font-semibold tabular-nums">
                                {{ money.format(Number(q.total)) }}
                            </td>
                            <td>
                                <span
                                    class="portal-status"
                                    :data-status="q.display_status"
                                    >{{ statuses[q.display_status] }}</span
                                >
                                <span
                                    v-if="q.payment_status"
                                    class="portal-status ml-1"
                                    :data-status="q.payment_status === 'paid' ? 'accepted' : q.payment_status === 'pending' ? 'sent' : 'rejected'"
                                    >{{ paymentLabels[q.payment_status] }}</span
                                >
                                <Link
                                    v-for="sale in q.sales ?? []"
                                    :key="sale.id"
                                    :href="showSale.url(sale.id)"
                                    class="portal-quote-link mt-1 text-xs underline"
                                    >Vendida · {{ sale.folio }}</Link
                                >
                            </td>
                            <td class="portal-quote-wide">
                                {{ date.format(new Date(q.created_at)) }}
                            </td>
                            <td class="portal-row-actions">
                                <div class="portal-quote-actions">
                                    <Button
                                        v-if="!q.user_id"
                                        variant="outline"
                                        size="sm"
                                        @click="take(q.id)"
                                        >Tomar</Button
                                    >
                                    <a
                                        :href="quotePdf.url(q.id)"
                                        target="_blank"
                                        rel="noopener"
                                        class="portal-icon-action"
                                        title="Ver PDF"
                                        :aria-label="`Ver PDF de ${q.folio}`"
                                    >
                                        <Eye aria-hidden="true" />
                                    </a>
                                    <a
                                        :href="quotePdf.url(q.id)"
                                        :download="`${q.folio}.pdf`"
                                        class="portal-icon-action"
                                        title="Descargar PDF"
                                        :aria-label="`Descargar PDF de ${q.folio}`"
                                    >
                                        <Download aria-hidden="true" />
                                    </a>
                                    <Link
                                        :href="editQuote.url(q.id)"
                                        class="portal-icon-action"
                                        title="Editar"
                                        :aria-label="`Editar ${q.folio}`"
                                    >
                                        <Pencil aria-hidden="true" />
                                    </Link>
                                    <DropdownMenu v-if="q.links">
                                        <DropdownMenuTrigger as-child>
                                            <button
                                                type="button"
                                                class="portal-icon-action"
                                                title="Compartir"
                                                :aria-label="`Compartir ${q.folio}`"
                                            >
                                                <Share2 aria-hidden="true" />
                                            </button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent
                                            class="portal-layer min-w-56"
                                            align="end"
                                        >
                                            <DropdownMenuItem
                                                v-if="q.links.whatsapp"
                                                as-child
                                            >
                                                <a
                                                    :href="q.links.whatsapp"
                                                    target="_blank"
                                                    rel="noopener"
                                                    @click="markSent(q)"
                                                >
                                                    <MessageCircle aria-hidden="true" />
                                                    Enviar por WhatsApp
                                                </a>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem @select="copyLink(q)">
                                                <Link2 aria-hidden="true" />
                                                Copiar enlace
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                v-if="canNativeShare"
                                                @select="shareNative(q)"
                                            >
                                                <Share2 aria-hidden="true" />
                                                Compartir…
                                            </DropdownMenuItem>
                                            <DropdownMenuItem as-child>
                                                <a
                                                    :href="q.links.public"
                                                    target="_blank"
                                                    rel="noopener"
                                                >
                                                    <ExternalLink aria-hidden="true" />
                                                    Ver como cliente
                                                </a>
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                    <button
                                        type="button"
                                        class="portal-icon-action is-danger"
                                        :title="
                                            cancellable(q)
                                                ? 'Cancelar cotización'
                                                : q.status === 'cancelled'
                                                  ? 'Ya está cancelada'
                                                  : 'Ya se vendió; no se puede cancelar'
                                        "
                                        :aria-label="`Cancelar ${q.folio}`"
                                        :disabled="!cancellable(q)"
                                        @click="cancel(q, $event)"
                                    >
                                        <Ban aria-hidden="true" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </TransitionGroup>
                </table>
            </div>
            <div v-else-if="loading" class="grid gap-2" aria-hidden="true">
                <div v-for="n in 5" :key="n" class="portal-skeleton" />
            </div>
            <EmptyState
                v-else
                class="portal-surface"
                :icon="FileText"
                title="Sin cotizaciones en esta vista"
                description="Cambia los filtros o crea una cotización."
            >
                <Button
                    v-if="f.search || f.status || f.source || f.mine || f.new"
                    variant="outline"
                    @click="clearFilters"
                    >Quitar filtros</Button
                >
                <Button v-else class="portal-primary" as-child>
                    <Link :href="createQuote.url()">Nueva cotización</Link>
                </Button>
            </EmptyState>
        </div>

        <nav
            v-if="quotes.last_page > 1"
            class="flex flex-wrap gap-1"
            aria-label="Páginas de cotizaciones"
        >
            <template v-for="(link, index) in quotes.links" :key="link.label">
                <Button
                    v-if="link.url"
                    :variant="link.active ? 'default' : 'outline'"
                    as-child
                >
                    <Link
                        :href="link.url"
                        :aria-current="link.active ? 'page' : undefined"
                        preserve-scroll
                    >
                        {{
                            index === 0
                                ? 'Anterior'
                                : index === quotes.links.length - 1
                                  ? 'Siguiente'
                                  : link.label
                        }}
                    </Link>
                </Button>
            </template>
        </nav>
    </section>
</template>
