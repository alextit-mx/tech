<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import {
    Barcode,
    Minus,
    Plus,
    Search,
    ShoppingCart,
    Trash2,
    UserRound,
    Volume2,
    VolumeX,
} from '@lucide/vue';
import PageHeader from '@/components/portal/PageHeader.vue';
import EmptyState from '@/components/portal/EmptyState.vue';
import {
    disableLeavingRow,
    useEditableRows,
} from '@/composables/useEditableRows';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import CustomerPicker from '@/components/CustomerPicker.vue';
import CashSessionForm from '@/components/portal/modal/CashSessionForm.vue';
import { useModal, useModalRoute } from '@/composables/useModal';
import type { ModalOptions } from '@/composables/useModal';
import { useCrudList } from '@/composables/useCrudList';
import SearchHighlight from '@/components/SearchHighlight.vue';
import type { PickedCustomer } from '@/lib/customers';
import { cash, pos } from '@/routes/admin';
import { usePortalConnection } from '@/composables/usePortalConnection';
import { alert } from '@/portal/alert';
import { notify } from '@/portal/notify';
import { playSound, soundPreferences, updateSound } from '@/portal/sound';
import { reportNetworkError } from '@/portal/connection';
import { agentAction, detectAgent } from '@/pos/printer';
import { useOfflinePos } from '@/composables/useOfflinePos';
import {
    isNetworkError,
    localSearch,
    offlineRef,
    randomToken,
    saleUuid,
} from '@/pos/offline';
import type { OfflineSale } from '@/pos/offline';
import { renderOfflineTicket } from '@/pos/escpos';
import { drawer } from '@/routes/admin/cash';
import { products, store } from '@/routes/admin/sales';
import {
    cashSuggestions,
    createPayment,
    paymentBalance,
    paymentShare,
    synchronizePayments,
} from '@/pos/payments';
import type { EditablePayment } from '@/pos/payments';
import type { CashSession, SaleLine } from '@/types/pos';
import { cents, money } from '@/types/pos';
const props = defineProps<{
    session: CashSession | null;
    cashExpected: number | null;
    customer: PickedCustomer;
    quote: {
        id: number;
        folio: string;
        discount: string;
        notes: string | null;
        expired: boolean;
        sales: { id: number; folio: string }[];
    } | null;
    items: SaleLine[];
    methods: Record<string, string>;
}>();
const { agent, refreshAgent } = usePortalConnection();
const {
    user,
    store: localStore,
    catalog,
    sales: pendingSales,
    offline,
    storageReady,
    refresh: refreshOutbox,
} = useOfflinePos();
const { open, active: modalActive } = useModal();
const { refresh: refreshCash } = useCrudList(['session', 'cashExpected']);
function cashModal(closing: boolean): ModalOptions {
    return {
        title: closing ? 'Cerrar caja' : 'Abre tu caja',
        description: closing
            ? 'Registra el efectivo contado para guardar el corte.'
            : 'Registra el fondo inicial para empezar a cobrar.',
        size: 'medium',
        query: { caja: closing ? 'cerrar' : 'abrir' },
        component: CashSessionForm,
        props: {
            closing,
            expected: props.cashExpected,
            canClose: async () => {
                await refreshOutbox();
                if (
                    !storageReady.value ||
                    offline.value ||
                    pendingSales.value.length
                ) {
                    return 'Conéctate y sincroniza las ventas pendientes antes de cerrar la caja.';
                }
            },
        },
        onSaved: () =>
            void refreshCash(
                undefined,
                closing
                    ? 'Corte guardado. Caja cerrada.'
                    : 'Caja abierta. Ya puedes cobrar ventas.',
            ),
    };
}
useModalRoute((query) => {
    if (offline.value) return;
    if (query.get('caja') === 'abrir' && !props.session)
        return cashModal(false);
    if (query.get('caja') === 'cerrar' && props.session) return cashModal(true);
});
const savingOffline = ref(false);
const completedLocal = ref<OfflineSale>();
let localDraft: OfflineSale | undefined;
let chargeTimer: ReturnType<typeof setTimeout>;
let removeNavigationGuard: (() => void) | undefined;
const openingDrawer = ref(false);
async function openDrawer() {
    if (openingDrawer.value || !props.session || !agent.value?.ready) return;
    openingDrawer.value = true;
    try {
        if (offline.value) {
            await agentAction('drawer');
            notify.success('Cajón abierto sin conexión.');
            return;
        }
        const token = decodeURIComponent(
            document.cookie
                .split('; ')
                .find((item) => item.startsWith('XSRF-TOKEN='))
                ?.slice(11) ?? '',
        );
        const response = await fetch(drawer.url(), {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token },
            credentials: 'same-origin',
        });
        if (!response.ok)
            throw new Error(
                'No se pudo registrar la apertura. Revisa que tu caja esté abierta.',
            );
        try {
            await agentAction('drawer');
            notify.success('Apertura de cajón registrada.');
        } catch {
            notify.error('El agente no pudo abrir el cajón.', {
                description: 'Se registró la apertura.',
            });
        }
    } catch (error) {
        if (isNetworkError(error)) reportNetworkError();
        notify.error('No se pudo abrir el cajón.', {
            description: error instanceof Error ? error.message : undefined,
        });
    } finally {
        openingDrawer.value = false;
    }
}
const customer = ref<PickedCustomer | null>(props.customer);
const form = useForm({
    client_uuid: saleUuid(),
    customer_id: props.customer.id as number | null,
    quote_id: props.quote?.id ?? null,
    confirm_resale: false,
    discount: Number(props.quote?.discount ?? 0),
    notes: props.quote?.notes ?? '',
    items: props.items.map((item) => ({
        ...item,
        serials: [...item.serials],
    })) as SaleLine[],
    payments: [createPayment()] as EditablePayment[],
});
const {
    key: lineKey,
    remove: removeLine,
    clearUndo,
} = useEditableRows(() => form.items);
watch(customer, (value) => {
    form.customer_id = value?.id ?? null;
});
const gross = computed(() =>
    form.items.reduce(
        (sum, item) => sum + cents(item.unit_price) * item.quantity,
        0,
    ),
);
const total = computed(() => Math.max(0, gross.value - cents(form.discount)));
const taxes = computed(() => {
    let running = 0,
        allocated = 0,
        base = 0;
    for (const item of form.items) {
        const value = cents(item.unit_price) * item.quantity;
        running += value;
        const next = gross.value
            ? Math.round((cents(form.discount) * running) / gross.value)
            : 0;
        base += Math.round((value - next + allocated) / 1.16);
        allocated = next;
    }
    return { base, tax: total.value - base };
});
watch(
    () => [total.value, form.payments] as const,
    () => {
        const synced = synchronizePayments(total.value, form.payments);
        synced.forEach((payment, index) => {
            if (form.payments[index].amount !== payment.amount)
                form.payments[index].amount = payment.amount;
        });
    },
    { deep: true, immediate: true },
);
const balance = computed(() => paymentBalance(total.value, form.payments));
const applied = computed(() => balance.value.applied);
const change = computed(() => balance.value.change);
const pieces = computed(() =>
    form.items.reduce((sum, item) => sum + Number(item.quantity), 0),
);
const blocked = computed(() => {
    if (completedLocal.value)
        return {
            reason: 'Venta guardada. Inicia una nueva venta.',
            target: 'pos-new-sale',
        };
    if (offline.value && props.quote)
        return {
            reason: 'Sin conexión no se puede convertir una cotización.',
            target: 'pos-search',
        };
    if (!props.session)
        return { reason: 'Abre tu caja', target: 'pos-open-cash' };
    if (!pieces.value)
        return { reason: 'Agrega productos', target: 'pos-search' };
    if (!customer.value)
        return { reason: 'Selecciona un cliente', target: 'pos-customer' };
    const invalid = form.items.findIndex(
        (item) =>
            !item.description.trim() ||
            item.unit_price === null ||
            item.unit_price === '' ||
            Number(item.unit_price) < 0 ||
            !Number.isInteger(Number(item.quantity)) ||
            item.quantity < 1,
    );
    if (invalid >= 0)
        return {
            reason: 'Revisa la descripción, cantidad y precio de las partidas',
            target: `pos-item-${lineKey(form.items[invalid])}`,
        };
    if (cents(form.discount) < 0 || cents(form.discount) > gross.value)
        return { reason: 'Revisa el descuento', target: 'pos-discount' };
    if (props.quote?.sales.length && !form.confirm_resale)
        return {
            reason: 'Confirma la nueva venta de esta cotización',
            target: 'pos-confirm-resale',
        };
    const invalidPayment = form.payments.findIndex(
        (p) => p.amount === '' || cents(p.amount) < 0,
    );
    if (invalidPayment >= 0)
        return {
            reason: 'Captura un importe aplicado válido',
            target: `pos-amount-${invalidPayment}`,
        };
    const unappliedCash = balance.value.rows.findIndex(
        (row) => row.unappliedCash,
    );
    if (unappliedCash >= 0)
        return {
            reason: 'Asigna un importe al efectivo recibido',
            target: `pos-amount-${unappliedCash}`,
        };
    const shortage = balance.value.rows.findIndex((row) => row.shortage > 0);
    if (shortage >= 0)
        return {
            reason: `Falta efectivo: ${money(balance.value.rows[shortage].shortage / 100)}`,
            target: `pos-received-${shortage}`,
        };
    if (balance.value.pending !== 0) {
        const index = form.payments.findIndex(
            (p) => p.method === 'cash' && p.automatic,
        );
        return {
            reason:
                balance.value.pending > 0
                    ? `Falta cubrir ${money(balance.value.pending / 100)}`
                    : `Exceso aplicado: ${money(-balance.value.pending / 100)}`,
            target: index >= 0 ? `pos-received-${index}` : 'pos-amount-0',
        };
    }
    return null;
});
const ready = computed(() => !blocked.value);
function remaining(index: number) {
    const payment = form.payments[index];
    payment.automatic = false;
    payment.amount = paymentShare(total.value, form.payments, index) / 100;
}
function addPayment() {
    form.payments.push(createPayment('debit'));
}
function receive(index: number, value: number) {
    form.payments[index].received = value / 100;
}
async function addFree() {
    form.items.push({
        product_id: null,
        sku: null,
        brand: '',
        model: '',
        description: '',
        quantity: 1,
        list_price: null,
        unit_price: 0,
        warranty: '12 MESES',
        serials: [],
    });
    await nextTick();
    document.getElementById(`pos-item-${lineKey(form.items.at(-1)!)}`)?.focus();
}
async function addProduct(item: SaleLine, scanned = false) {
    const existing = form.items.find(
        (row) => row.product_id === item.product_id,
    );
    if (existing) existing.quantity++;
    else form.items.push({ ...item, quantity: 1, serials: [] });
    if (scanned) playSound('scan');
    const key = lineKey(existing ?? form.items.at(-1)!);
    query.value = '';
    results.value = [];
    searchMessage.value = '';
    document.getElementById('pos-search')?.focus();
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    await nextTick();
    const row = document.getElementById(`pos-line-${key}`);
    if (row) {
        row.getAnimations().forEach((animation) => animation.cancel());
        row.animate(
            [
                { backgroundColor: 'var(--portal-notice-success-bg)' },
                { backgroundColor: 'transparent' },
            ],
            { duration: 720, easing: 'ease-out' },
        );
    }
}
const stockWarnings = computed(
    () =>
        new Map(
            form.items.flatMap((item) =>
                item.product_id &&
                item.quantity > (item.stock ?? 0) + (item.stock_24h ?? 0)
                    ? [
                          [
                              lineKey(item),
                              {
                                  quantity: item.quantity,
                                  description: item.description,
                              },
                          ],
                      ]
                    : [],
            ),
        ),
);
watch(stockWarnings, (current, previous) => {
    for (const [key, item] of current) {
        if (item.quantity <= (previous.get(key)?.quantity ?? 0)) continue;
        notify.warning('Existencias insuficientes', {
            id: `pos-stock-${key}`,
            description: item.description,
            sound: 'stock',
        });
    }
});
function updatePrices() {
    form.items.forEach((item) => {
        if (item.current_price != null) item.unit_price = item.current_price;
    });
}
const query = ref('');
const results = ref<SaleLine[]>([]);
const searching = ref(false);
const searchMessage = ref('');
const active = ref(0);
let timer: ReturnType<typeof setTimeout>;
let controller: AbortController | undefined;
watch(query, (value) => {
    clearTimeout(timer);
    controller?.abort();
    results.value = [];
    searchMessage.value = '';
    searching.value = false;
    if (value.trim().length < 2) return;
    timer = setTimeout(() => search(false), 180);
});
function missingCode(code: string) {
    notify.error('Código no encontrado', {
        id: 'pos-missing-code',
        description: code,
        sound: 'missing',
    });
}
async function search(exact: boolean, localOnly = false) {
    clearTimeout(timer);
    controller?.abort();
    const code = query.value.trim();
    if (!code) return;
    const request = new AbortController();
    controller = request;
    searching.value = true;
    searchMessage.value = '';
    try {
        if (offline.value || localOnly) {
            if (!catalog.value) {
                searchMessage.value =
                    'No hay una instantánea del catálogo. Puedes agregar partidas libres.';
                if (exact) missingCode(code);
                return;
            }
            const rows = localSearch(catalog.value, query.value, exact);
            if (exact && rows.length === 1) void addProduct(rows[0], true);
            else {
                results.value = rows;
                active.value = 0;
                if (!rows.length) {
                    if (exact) missingCode(code);
                    else
                        searchMessage.value =
                            'No se encontraron productos en el catálogo guardado.';
                }
            }
            return;
        }
        const response = await fetch(
            products.url({ query: { q: query.value, exact: exact ? 1 : 0 } }),
            { headers: { Accept: 'application/json' }, signal: request.signal },
        );
        if (!response.ok) {
            searchMessage.value =
                'No se pudo buscar. Revisa tu sesión e intenta de nuevo.';
            return;
        }
        const rows: SaleLine[] = await response.json();
        if (request.signal.aborted) return;
        if (exact && rows.length === 1) {
            void addProduct(rows[0], true);
            return;
        }
        if (exact && results.value.length) {
            addProduct(results.value[active.value]);
            return;
        }
        results.value = rows;
        active.value = 0;
        if (!rows.length) {
            if (exact) missingCode(code);
            else searchMessage.value = 'No se encontraron productos.';
        }
    } catch (error) {
        if (!request.signal.aborted) {
            if (isNetworkError(error)) {
                reportNetworkError();
                searching.value = false;
                void search(exact, true);
            } else searchMessage.value = 'No se pudo buscar. Intenta de nuevo.';
        }
    } finally {
        if (!request.signal.aborted) searching.value = false;
    }
}
function searchKey(event: KeyboardEvent) {
    if (event.key === 'Enter') {
        event.preventDefault();
        void search(true);
    }
    if (event.key === 'Escape') {
        results.value = [];
    }
    if (['ArrowDown', 'ArrowUp'].includes(event.key) && results.value.length) {
        event.preventDefault();
        active.value =
            (active.value +
                (event.key === 'ArrowDown' ? 1 : -1) +
                results.value.length) %
            results.value.length;
    }
}
async function printLocal(sale: OfflineSale, drawer = false) {
    try {
        const status = await detectAgent();
        if (!status?.ready || !catalog.value) throw new Error();
        await agentAction('print', {
            data: renderOfflineTicket(
                sale,
                catalog.value.ticket,
                status.width,
                drawer,
            ),
        });
        notify.success('Ticket provisional impreso', { sound: false });
    } catch {
        notify.error('No se pudo imprimir el ticket provisional.', {
            description: `Anota el folio ${sale.offline_ref} y revisa el agente de impresión.`,
        });
        void refreshAgent();
    }
}
async function saveOffline() {
    if (savingOffline.value || completedLocal.value) return;
    if (props.quote) {
        notify.warning('Sin conexión no se puede convertir una cotización.', {
            sound: 'offline',
        });
        return;
    }
    if (!props.session || !storageReady.value || !localStore) {
        notify.error('No se pudo guardar la venta.', {
            description:
                'Revisa que tu caja y la bandeja local estén disponibles. Conserva el carrito.',
        });
        return;
    }
    savingOffline.value = true;
    try {
        if (
            !(await alert.confirm('Guardar venta sin internet', {
                text: 'Guarda la venta en esta computadora e imprime un ticket provisional.',
                tone: 'offline',
                buttons: [
                    { id: 'accept', label: 'Guardar venta' },
                    { id: 'cancel', label: 'Cancelar' },
                ],
            }))
        )
            return;
        const receipt = { total: total.value, change: change.value };
        localDraft = JSON.parse(
            JSON.stringify({
                client_uuid: form.client_uuid,
                user_id: user.id,
                seller: user.name,
                public_token: localDraft?.public_token ?? randomToken(),
                offline_ref: localDraft?.offline_ref ?? offlineRef(),
                offline_at: localDraft?.offline_at ?? new Date().toISOString(),
                cash_session_id: props.session.id,
                items: form.items.map((item) => ({
                    ...item,
                    serials: item.serials.slice(0, item.quantity),
                })),
                payments: form.payments.map(
                    ({ method, amount, received, reference }) => ({
                        method,
                        amount,
                        received: method === 'cash' ? received : null,
                        reference,
                    }),
                ),
                discount: form.discount,
                notes: form.notes,
                state: 'pendiente',
            }),
        ) as OfflineSale;
        const saved = await localStore.list();
        const existing = saved.find(
            (sale) => sale.client_uuid === localDraft?.client_uuid,
        );
        if (!existing)
            while (
                saved.some(
                    (sale) => sale.offline_ref === localDraft?.offline_ref,
                )
            )
                localDraft.offline_ref = offlineRef();
        if (!existing) await localStore.save(localDraft);
        localDraft = existing ?? localDraft;
        completedLocal.value = localDraft;
        await refreshOutbox();
        const sale = localDraft;
        await printLocal(sale, true);
        void alert.success('Venta guardada sin internet', {
            text: `Folio provisional ${sale.offline_ref}`,
            tone: 'offline',
            sound: 'charge',
            duration: receipt.change ? undefined : 4000,
            facts: [
                { label: 'Total cobrado', value: money(receipt.total / 100) },
                {
                    label: 'Cambio',
                    value: money(receipt.change / 100),
                    prominent: true,
                },
            ],
            buttons: [
                { id: 'new', label: 'Nueva venta', run: newSale },
                {
                    id: 'print',
                    label: 'Reimprimir ticket',
                    keepOpen: true,
                    run: () => printLocal(sale),
                },
            ],
        });
    } catch {
        void alert.error('No se pudo guardar la venta', {
            text: 'Conserva el carrito y vuelve a intentar. Mantén la página abierta.',
        });
    } finally {
        savingOffline.value = false;
    }
}
function charge() {
    if (form.processing || savingOffline.value || completedLocal.value) return;
    if (blocked.value) {
        const target = document.getElementById(blocked.value.target);
        (
            target?.querySelector<HTMLElement>('input, select, textarea') ??
            target
        )?.focus();
        return;
    }
    clearUndo();
    if (offline.value || !navigator.onLine) {
        void saveOffline();
        return;
    }
    form.transform((data) => ({
        ...data,
        payments: data.payments.map(
            ({ method, amount, received, reference }) => ({
                method,
                amount,
                received: method === 'cash' ? received : null,
                reference,
            }),
        ),
        items: data.items.map((item) => ({
            ...item,
            serials: item.serials.slice(0, item.quantity),
        })),
    }));
    form.clearErrors();
    let timedOut = false;
    form.post(store.url(), {
        onCancelToken: (token) => {
            chargeTimer = setTimeout(() => {
                timedOut = true;
                token.cancel();
            }, 15_000);
        },
        onCancel: () => {
            if (timedOut) {
                reportNetworkError();
                void saveOffline();
            }
        },
        onNetworkError: () => {
            void saveOffline();
            return false;
        },
        onFinish: () => clearTimeout(chargeTimer),
        onError: (errors) => {
            void alert.error('No se pudo cobrar', {
                text: Object.values(errors).flat().join('\n'),
            });
        },
        onHttpException: () => {
            void alert.error('No se pudo cobrar', {
                text: 'Intenta de nuevo. El carrito se conserva.',
            });
            return false;
        },
    });
}
async function newSale() {
    if (form.processing || savingOffline.value) return;
    if (
        !completedLocal.value &&
        form.items.length &&
        !(await alert.confirm('¿Empezar una nueva venta?', {
            text: 'Se vaciará el carrito actual.',
            buttons: [
                { id: 'accept', label: 'Vaciar carrito' },
                { id: 'cancel', label: 'Cancelar' },
            ],
        }))
    )
        return;
    clearUndo();
    if (offline.value || completedLocal.value || pendingSales.value.length) {
        form.reset();
        form.items = [];
        form.discount = 0;
        form.notes = '';
        form.quote_id = null;
        form.payments = [createPayment()];
        form.client_uuid = saleUuid();
        form.clearErrors();
        completedLocal.value = undefined;
        localDraft = undefined;
        customer.value = catalog.value?.customer ?? props.customer;
        document.getElementById('pos-search')?.focus();
    } else router.get(pos.url(), {}, { preserveState: false });
}
function keyboard(event: KeyboardEvent) {
    if (modalActive()) return;
    if (
        event.defaultPrevented ||
        (event.target instanceof HTMLElement &&
            event.target.closest('[role="dialog"]'))
    )
        return;
    if (event.key === 'F2') {
        event.preventDefault();
        document.getElementById('pos-search')?.focus();
    }
    if (event.key === 'F8') {
        event.preventDefault();
        charge();
    }
    if (event.key === 'F4') {
        event.preventDefault();
        newSale();
    }
}
function guardOfflineNavigation(event: Event) {
    if (pendingSales.value.length) {
        event.preventDefault();
        notify.warning(
            'Sube las ventas pendientes antes de salir del punto de venta.',
            { id: 'pos-pending-nav' },
        );
    }
}
onMounted(() => {
    void refreshAgent();
    window.addEventListener('focus', refreshAgent);
    window.addEventListener('keydown', keyboard);
    window.addEventListener(
        'portal-offline-navigation',
        guardOfflineNavigation,
    );
    removeNavigationGuard = router.on('before', (event) => {
        if (
            offline.value &&
            pendingSales.value.length &&
            event.detail.visit.method === 'get'
        ) {
            notify.warning(
                'Sube las ventas pendientes antes de salir del punto de venta.',
                { id: 'pos-pending-nav' },
            );
            return false;
        }
    });
});
watch(offline, (value) => {
    if (value)
        customer.value = catalog.value?.customer ?? {
            id: props.customer.id,
            name: 'Público en general',
            phone: null,
        };
});
onBeforeUnmount(() => {
    clearTimeout(timer);
    clearTimeout(chargeTimer);
    removeNavigationGuard?.();
    controller?.abort();
    window.removeEventListener('focus', refreshAgent);
    window.removeEventListener('keydown', keyboard);
    window.removeEventListener(
        'portal-offline-navigation',
        guardOfflineNavigation,
    );
});
</script>
<template>
    <Head title="Punto de venta" />
    <section class="portal-pilot portal-pos">
        <PageHeader title="Punto de venta">
            <template #meta>
                <p class="portal-pos-shortcuts">
                    <span class="portal-pos-cash" :data-open="!!session">
                        <i aria-hidden="true" />
                        {{ session ? 'Caja abierta' : 'Caja cerrada' }}
                    </span>
                    <span><kbd>F2</kbd> Buscar</span
                    ><span><kbd>F4</kbd> Nueva venta</span
                    ><span><kbd>F8</kbd> Cobrar</span>
                </p>
            </template>
            <template #actions>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label="Sonido del punto de venta"
                    :aria-pressed="soundPreferences.enabled"
                    :title="
                        soundPreferences.enabled
                            ? 'Silenciar avisos'
                            : 'Activar sonido'
                    "
                    @click="updateSound({ enabled: !soundPreferences.enabled })"
                >
                    <Volume2
                        v-if="soundPreferences.enabled"
                        aria-hidden="true"
                    />
                    <VolumeX v-else aria-hidden="true" />
                </Button>
                <Button
                    v-if="session && agent?.ready"
                    variant="outline"
                    :disabled="openingDrawer"
                    @click="openDrawer"
                    >Abrir cajón</Button
                >
                <Button
                    id="pos-new-sale"
                    variant="outline"
                    title="Nueva venta (F4)"
                    aria-keyshortcuts="F4"
                    :disabled="form.processing || savingOffline"
                    as-child
                    ><Link :href="pos().url" @click.prevent="newSale"
                        >Nueva venta</Link
                    ></Button
                >
                <Button
                    v-if="session && !offline"
                    variant="outline"
                    @click="open(cashModal(true), $event)"
                    >Cerrar caja</Button
                >
                <Button variant="outline" as-child
                    ><Link :href="cash.url()" :aria-disabled="offline"
                        >Mi caja</Link
                    ></Button
                >
            </template>
        </PageHeader>
        <div v-if="completedLocal" class="portal-pos-receipt">
            <span
                >Venta guardada ·
                <strong>{{ completedLocal.offline_ref }}</strong></span
            >
            <Button variant="outline" @click="printLocal(completedLocal)"
                >Reimprimir ticket provisional</Button
            >
        </div>
        <div v-if="!session" id="pos-open-cash" tabindex="-1" class="space-y-3">
            <Button
                v-if="!offline"
                class="portal-primary"
                @click="open(cashModal(false), $event)"
                >Abrir caja</Button
            >
            <p role="status" class="text-sm text-destructive">Abre tu caja</p>
            <Button id="pos-charge" disabled>{{
                `Cobrar ${money(total / 100)}`
            }}</Button>
        </div>
        <template v-else>
            <div v-if="quote" class="space-y-2 rounded-lg border p-3 text-sm">
                <p>
                    Desde {{ quote.folio }} · Se conservan los precios de la
                    cotización.
                </p>
                <div
                    v-if="quote.expired"
                    class="flex flex-wrap items-center gap-2"
                >
                    <p role="status">La cotización está vencida.</p>
                    <Button size="sm" variant="outline" @click="updatePrices"
                        >Actualizar a precios del día</Button
                    >
                </div>
                <label v-if="quote.sales.length" class="flex items-start gap-2"
                    ><input
                        id="pos-confirm-resale"
                        v-model="form.confirm_resale"
                        type="checkbox"
                        class="mt-1"
                    /><span
                        >Ya vendida:
                        {{ quote.sales.map((sale) => sale.folio).join(', ') }}.
                        Confirmo que quiero venderla otra vez.</span
                    ></label
                >
            </div>
            <div
                id="pos-customer"
                tabindex="-1"
                class="portal-surface portal-pos-customer"
            >
                <span class="portal-pos-customer-label">Cliente</span>
                <div v-if="offline" class="portal-customer" data-layout="bar">
                    <div class="portal-customer-current">
                        <span
                            class="portal-customer-avatar"
                            data-fallback
                            aria-hidden="true"
                            ><UserRound class="size-5"
                        /></span>
                        <div class="portal-customer-info">
                            <p class="portal-customer-name">
                                {{ props.customer.name }}
                            </p>
                            <p class="portal-customer-meta">
                                Sin internet: anota nombre y teléfono en las
                                notas de la venta.
                            </p>
                        </div>
                    </div>
                </div>
                <CustomerPicker
                    v-else
                    v-model="customer"
                    editable
                    layout="bar"
                    :fallback="props.customer"
                    :error="form.errors.customer_id"
                />
            </div>
            <div class="portal-workbench portal-pos-workbench">
                <div class="min-w-0 space-y-4">
                    <div class="portal-surface portal-pos-lookup">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <label for="pos-search" class="font-semibold"
                                >Producto, SKU o código de barras</label
                            >
                            <Barcode
                                :size="21"
                                class="text-muted-foreground"
                                aria-hidden="true"
                            />
                        </div>
                        <div class="relative">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            /><Input
                                id="pos-search"
                                name="product_search"
                                spellcheck="false"
                                aria-keyshortcuts="F2"
                                title="Buscar producto (F2)"
                                v-model="query"
                                class="pl-9"
                                placeholder="Escanea un código y presiona Enter"
                                role="combobox"
                                :aria-expanded="results.length > 0"
                                aria-controls="pos-results"
                                :aria-activedescendant="
                                    results.length
                                        ? `pos-result-${active}`
                                        : undefined
                                "
                                autocomplete="off"
                                @keydown="searchKey"
                            />
                        </div>
                        <div
                            v-if="searching || searchMessage"
                            role="status"
                            class="mt-2 text-sm text-muted-foreground"
                        >
                            <template v-if="searching">
                                <span class="sr-only">Buscando productos…</span>
                                <div
                                    class="portal-skeleton"
                                    aria-hidden="true"
                                />
                            </template>
                            <template v-else>{{ searchMessage }}</template>
                        </div>
                        <ul
                            v-if="results.length"
                            id="pos-results"
                            role="listbox"
                            aria-label="Productos"
                            class="portal-search-results max-h-80 overflow-y-auto"
                        >
                            <li
                                v-for="(item, index) in results"
                                :id="`pos-result-${index}`"
                                :key="item.product_id!"
                                role="option"
                                :aria-selected="active === index"
                            >
                                <button
                                    type="button"
                                    class="flex w-full gap-3 p-3 text-left hover:bg-accent"
                                    :class="{ 'bg-accent': active === index }"
                                    @click="addProduct(item)"
                                >
                                    <img
                                        :src="item.image"
                                        alt=""
                                        width="40"
                                        height="40"
                                        class="size-10 rounded border object-contain"
                                    /><span class="min-w-0 flex-1"
                                        ><SearchHighlight
                                            :text="item.description"
                                            :query="query"
                                        /><small
                                            class="block text-muted-foreground"
                                            >{{ item.sku }} · Local
                                            {{ item.stock }} · 24 h
                                            {{ item.stock_24h }}</small
                                        ></span
                                    ><span
                                        class="text-sm font-medium tabular-nums"
                                        >{{
                                            item.unit_price == null
                                                ? 'Cotizar'
                                                : money(item.unit_price)
                                        }}</span
                                    >
                                </button>
                            </li>
                        </ul>
                    </div>
                    <div class="rounded-xl border">
                        <div class="portal-panel-heading">
                            <h2 class="font-semibold">
                                Carrito
                                <span
                                    class="text-sm font-normal text-muted-foreground"
                                    >· {{ pieces }}
                                    {{
                                        pieces === 1 ? 'pieza' : 'piezas'
                                    }}</span
                                >
                            </h2>
                            <Button size="sm" variant="outline" @click="addFree"
                                ><Plus class="size-4" />Partida libre</Button
                            >
                        </div>
                        <EmptyState
                            v-if="!form.items.length"
                            title="El carrito está vacío"
                            description="Escanea un código, busca un producto o agrega una partida libre."
                            :icon="ShoppingCart"
                        />
                        <TransitionGroup
                            name="portal-list"
                            @before-leave="disableLeavingRow"
                            tag="div"
                            class="portal-entry-list"
                        >
                            <article
                                v-for="(item, index) in form.items"
                                :id="`pos-line-${lineKey(item)}`"
                                :key="lineKey(item)"
                                class="portal-pos-line"
                            >
                                <div class="portal-pos-line-row">
                                    <div class="portal-pos-line-info">
                                        <Input
                                            :id="`pos-item-${lineKey(item)}`"
                                            v-model="item.description"
                                            :aria-label="`Descripción de partida ${index + 1}`"
                                            placeholder="Descripción de la partida…"
                                            class="portal-pos-line-name"
                                        />
                                        <div class="portal-pos-line-meta">
                                            <span>{{
                                                [
                                                    item.sku,
                                                    item.brand,
                                                    item.model,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ') ||
                                                'Partida libre'
                                            }}</span>
                                            <span
                                                v-if="
                                                    item.list_price != null &&
                                                    cents(item.unit_price) <
                                                        cents(item.list_price)
                                                "
                                                class="portal-pos-tag"
                                                :title="`Precio de catálogo ${money(item.list_price)}`"
                                                >−{{
                                                    money(
                                                        (cents(
                                                            item.list_price,
                                                        ) -
                                                            cents(
                                                                item.unit_price,
                                                            )) /
                                                            100,
                                                    )
                                                }}
                                                c/u</span
                                            >
                                            <span
                                                v-if="
                                                    item.product_id &&
                                                    item.quantity >
                                                        (item.stock ?? 0) +
                                                            (item.stock_24h ??
                                                                0)
                                                "
                                                role="status"
                                                class="portal-pos-tag"
                                                data-tone="warn"
                                                :title="`Existencias insuficientes: local ${item.stock}, 24 h ${item.stock_24h}`"
                                                >Sobre pedido · local
                                                {{ item.stock }} · 24 h
                                                {{ item.stock_24h }}</span
                                            >
                                            <details
                                                class="portal-pos-line-extra"
                                            >
                                                <summary>
                                                    Series y garantía{{
                                                        item.serials.filter(
                                                            Boolean,
                                                        ).length
                                                            ? ` · ${item.serials.filter(Boolean).length} series`
                                                            : ''
                                                    }}
                                                </summary>
                                                <div
                                                    class="grid gap-2 sm:grid-cols-2"
                                                >
                                                    <label
                                                        class="grid gap-1 text-xs"
                                                        >Garantía<Input
                                                            v-model="
                                                                item.warranty
                                                            "
                                                            :aria-label="`Garantía de partida ${index + 1}`" /></label
                                                    ><label
                                                        v-for="piece in Math.min(
                                                            999,
                                                            Math.max(
                                                                0,
                                                                Number(
                                                                    item.quantity,
                                                                ),
                                                            ),
                                                        )"
                                                        :key="piece"
                                                        class="grid gap-1 text-xs"
                                                        >Serie de pieza
                                                        {{ piece }}
                                                        (opcional)<Input
                                                            v-model="
                                                                item.serials[
                                                                    piece - 1
                                                                ]
                                                            "
                                                            maxlength="80"
                                                            :aria-label="`Serie ${piece} de partida ${index + 1}`"
                                                    /></label>
                                                </div>
                                            </details>
                                        </div>
                                    </div>
                                    <div
                                        class="portal-pos-qty"
                                        role="group"
                                        aria-label="Piezas"
                                    >
                                        <button
                                            type="button"
                                            :aria-label="`Una pieza menos en partida ${index + 1}`"
                                            :disabled="item.quantity <= 1"
                                            @click="
                                                item.quantity = Math.max(
                                                    1,
                                                    Number(item.quantity) - 1,
                                                )
                                            "
                                        >
                                            <Minus
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                        <input
                                            v-model.number="item.quantity"
                                            type="number"
                                            inputmode="numeric"
                                            min="1"
                                            max="999"
                                            :aria-label="`Cantidad de partida ${index + 1}`"
                                        />
                                        <button
                                            type="button"
                                            :aria-label="`Una pieza más en partida ${index + 1}`"
                                            :disabled="item.quantity >= 999"
                                            @click="
                                                item.quantity = Math.min(
                                                    999,
                                                    Number(item.quantity) + 1,
                                                )
                                            "
                                        >
                                            <Plus
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </div>
                                    <label class="portal-pos-price"
                                        ><span aria-hidden="true">$</span
                                        ><input
                                            v-model="item.unit_price"
                                            type="number"
                                            inputmode="decimal"
                                            min="0"
                                            step="0.01"
                                            :aria-label="`Precio de partida ${index + 1}`"
                                    /></label>
                                    <output
                                        class="portal-pos-line-total"
                                        :aria-label="`Importe de partida ${index + 1}`"
                                        >{{
                                            money(
                                                (cents(item.unit_price) *
                                                    item.quantity) /
                                                    100,
                                            )
                                        }}</output
                                    >
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="portal-pos-line-remove"
                                        :aria-label="`Quitar partida ${index + 1}`"
                                        title="Quitar partida"
                                        @click="removeLine(index)"
                                        ><Trash2 class="size-4"
                                    /></Button>
                                </div>
                            </article>
                        </TransitionGroup>
                    </div>
                    <label class="grid gap-2 text-sm"
                        >Notas de la venta<Textarea
                            v-model="form.notes"
                            rows="2"
                            maxlength="2000"
                    /></label>
                </div>
                <aside class="portal-pos-aside">
                    <div class="portal-surface space-y-3 p-4">
                        <div class="portal-summary-heading">
                            <h2>Cobro</h2>
                            <span>MXN · IVA incluido</span>
                        </div>
                        <p v-if="offline" class="text-sm">
                            Cobra con la terminal antes de registrar
                        </p>
                        <label class="grid gap-1 text-xs text-muted-foreground"
                            >Descuento general con IVA<Input
                                id="pos-discount"
                                v-model="form.discount"
                                type="number"
                                min="0"
                                step="0.01"
                        /></label>
                        <dl class="space-y-1 text-sm tabular-nums">
                            <div class="flex justify-between">
                                <dt>Subtotal</dt>
                                <dd>{{ money(taxes.base / 100) }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt>IVA 16 %</dt>
                                <dd>{{ money(taxes.tax / 100) }}</dd>
                            </div>
                            <div class="portal-summary-total">
                                <dt>Total</dt>
                                <dd class="portal-total">
                                    {{ money(total / 100) }}
                                </dd>
                            </div>
                        </dl>
                        <p
                            v-if="blocked"
                            role="status"
                            aria-live="polite"
                            class="text-sm text-destructive"
                        >
                            {{ blocked.reason }}
                        </p>
                        <Button
                            id="pos-charge"
                            class="portal-primary w-full"
                            title="Cobrar (F8)"
                            aria-keyshortcuts="F8"
                            :disabled="
                                !ready || form.processing || savingOffline
                            "
                            @click="charge"
                            >{{
                                form.processing
                                    ? 'Cobrando…'
                                    : `Cobrar ${money(total / 100)}`
                            }}</Button
                        >
                        <div
                            v-for="(payment, index) in form.payments"
                            :key="index"
                            class="space-y-2 border-t pt-3"
                        >
                            <div class="flex items-end gap-2">
                                <label class="grid min-w-0 flex-1 gap-1 text-xs"
                                    >Forma de pago<select
                                        v-model="payment.method"
                                        class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                                    >
                                        <option
                                            v-for="(label, key) in methods"
                                            :key="key"
                                            :value="key"
                                        >
                                            {{ label }}
                                        </option>
                                    </select></label
                                ><Button
                                    variant="ghost"
                                    size="icon"
                                    :disabled="form.payments.length === 1"
                                    :aria-label="`Quitar pago ${index + 1}`"
                                    @click="form.payments.splice(index, 1)"
                                    ><Trash2 class="size-4"
                                /></Button>
                            </div>
                            <template v-if="payment.method === 'cash'">
                                <label class="grid gap-1 text-sm font-medium"
                                    >Recibido<Input
                                        :id="`pos-received-${index}`"
                                        v-model="payment.received"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        :aria-label="`Recibido del pago ${index + 1}`"
                                /></label>
                                <div class="flex flex-wrap gap-1">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        @click="
                                            receive(
                                                index,
                                                paymentShare(
                                                    total,
                                                    form.payments,
                                                    index,
                                                ),
                                            )
                                        "
                                        >Exacto</Button
                                    >
                                    <Button
                                        v-for="value in cashSuggestions(
                                            paymentShare(
                                                total,
                                                form.payments,
                                                index,
                                            ),
                                        )"
                                        :key="value"
                                        size="sm"
                                        variant="outline"
                                        @click="receive(index, value)"
                                        >{{ money(value / 100) }}</Button
                                    >
                                </div>
                                <p
                                    v-if="balance.rows[index].shortage"
                                    role="status"
                                    class="text-sm text-destructive"
                                >
                                    Falta efectivo:
                                    {{
                                        money(
                                            balance.rows[index].shortage / 100,
                                        )
                                    }}
                                </p>
                            </template>
                            <label v-else class="grid gap-1 text-xs"
                                >Referencia (opcional)<Input
                                    v-model="payment.reference"
                                    maxlength="255"
                            /></label>
                            <label class="grid gap-1 text-xs"
                                >Importe aplicado<Input
                                    :id="`pos-amount-${index}`"
                                    v-model="payment.amount"
                                    @update:model-value="
                                        payment.automatic = false
                                    "
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    :aria-label="`Importe del pago ${index + 1}`"
                            /></label>
                            <Button
                                size="sm"
                                variant="ghost"
                                @click="remaining(index)"
                                >Aplicar saldo pendiente</Button
                            >
                        </div>
                        <Button
                            size="sm"
                            variant="outline"
                            class="w-full"
                            @click="addPayment"
                            ><Plus class="size-4" />Agregar pago</Button
                        >
                        <dl
                            aria-live="polite"
                            class="space-y-1 border-t pt-3 text-sm tabular-nums"
                        >
                            <div class="flex justify-between">
                                <dt>
                                    {{
                                        applied > total
                                            ? 'Exceso aplicado'
                                            : 'Pendiente'
                                    }}
                                </dt>
                                <dd>
                                    {{ money(Math.abs(total - applied) / 100) }}
                                </dd>
                            </div>
                            <div class="flex justify-between font-semibold">
                                <dt>Cambio en efectivo</dt>
                                <dd>{{ money(change / 100) }}</dd>
                            </div>
                        </dl>
                    </div>
                </aside>
            </div>
        </template>
    </section>
</template>
