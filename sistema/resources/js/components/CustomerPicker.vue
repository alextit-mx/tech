<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import {
    LoaderCircle,
    Pencil,
    Repeat2,
    Search,
    UserPlus,
    UserRound,
} from '@lucide/vue';
import { useModal, useModalRoute } from '@/composables/useModal';
import type { ModalOptions } from '@/composables/useModal';
import { modalData } from '@/composables/useModalForm';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { lookup, show } from '@/routes/admin/customers';
import CustomerForm from '@/components/CustomerForm.vue';
import { customerAddress } from '@/lib/customers';
import type { PickedCustomer, SatCatalogs } from '@/lib/customers';
export type { PickedCustomer } from '@/lib/customers';

const model = defineModel<PickedCustomer | null>({ required: true });
const props = defineProps<{
    error?: string;
    sat?: SatCatalogs;
    editable?: boolean;
    /** Cliente de mostrador para volver con un toque (p. ej. "Público en general"). */
    fallback?: PickedCustomer;
    /** "bar": una sola fila compacta (punto de venta). */
    layout?: 'card' | 'bar';
}>();

const uid = `customer-${Math.random().toString(36).slice(2, 8)}`;
const query = ref('');
const results = ref<PickedCustomer[]>([]);
const changing = ref(false);
const focused = ref(false);
const active = ref(0);
const input = ref<InstanceType<typeof Input>>();
const page = usePage<{ sat: SatCatalogs }>();
const { open } = useModal();

function customerModal(id?: number): ModalOptions {
    return {
        title: id ? 'Editar cliente' : 'Nuevo cliente',
        size: 'large',
        component: CustomerForm,
        query: { cliente: id ?? 'nuevo' },
        props: { initialName: query.value, sat: props.sat ?? page.props.sat },
        load: id
            ? async () => ({ customer: await modalData(show.url(id)) })
            : undefined,
        onSaved: choose,
    };
}
useModalRoute((query) => {
    const value = query.get('cliente');
    if (value === 'nuevo') return customerModal();
    const id = Number(value);
    if (props.editable && Number.isInteger(id) && id > 0)
        return customerModal(id);
});

const searchError = ref('');
const loading = ref(false);
let timer: number | undefined;
let controller: AbortController | undefined;
onBeforeUnmount(() => {
    window.clearTimeout(timer);
    controller?.abort();
});

const searching = computed(() => !model.value || changing.value);
const isFallback = computed(
    () => !!props.fallback && model.value?.id === props.fallback.id,
);
const term = computed(() => query.value.trim());

type Option = { type: 'customer'; customer: PickedCustomer } | { type: 'new' };
const options = computed<Option[]>(() => {
    const list: Option[] = [];
    if (props.fallback && !term.value && model.value?.id !== props.fallback.id)
        list.push({ type: 'customer', customer: props.fallback });
    for (const customer of results.value)
        list.push({ type: 'customer', customer });
    if (term.value.length >= 2 && !loading.value) list.push({ type: 'new' });
    return list;
});
const expanded = computed(() => focused.value && options.value.length > 0);

function title(customer: PickedCustomer) {
    return customer.company || customer.legal_name || customer.name;
}
function details(customer: PickedCustomer) {
    return [
        title(customer) !== customer.name ? customer.name : '',
        customer.phone,
        customer.rfc,
    ]
        .filter(Boolean)
        .join(' · ');
}
function initials(customer: PickedCustomer) {
    return (
        title(customer)
            .split(/\s+/)
            .filter((word) => /[\p{L}\d]/u.test(word))
            .slice(0, 2)
            .map((word) => word[0])
            .join('')
            .toUpperCase() || '?'
    );
}

function search() {
    window.clearTimeout(timer);
    controller?.abort();
    results.value = [];
    searchError.value = '';
    loading.value = false;
    active.value = 0;
    if (term.value.length < 2) return;
    loading.value = true;
    timer = window.setTimeout(async () => {
        controller = new AbortController();
        const request = controller;
        try {
            const response = await fetch(
                lookup.url({ query: { q: term.value } }),
                {
                    headers: { Accept: 'application/json' },
                    signal: request.signal,
                },
            );
            if (!response.ok) throw new Error();
            results.value = await response.json();
            if (!results.value.length)
                searchError.value = 'Sin coincidencias: puedes registrarlo.';
        } catch {
            if (!request.signal.aborted)
                searchError.value = 'No se pudo buscar. Intenta de nuevo.';
        } finally {
            if (!request.signal.aborted) loading.value = false;
        }
    }, 160);
}
function choose(customer: PickedCustomer) {
    controller?.abort();
    window.clearTimeout(timer);
    model.value = customer;
    results.value = [];
    query.value = '';
    searchError.value = '';
    loading.value = false;
    changing.value = false;
}
function pick(option: Option, event?: Event) {
    if (option.type === 'new') open(customerModal(), event);
    else choose(option.customer);
}
async function startChange() {
    changing.value = true;
    await nextTick();
    (input.value?.$el as HTMLInputElement | undefined)?.focus();
}
function cancelChange() {
    changing.value = false;
    query.value = '';
    results.value = [];
    searchError.value = '';
}
function keydown(event: KeyboardEvent) {
    const count = options.value.length;
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        if (!count) return;
        event.preventDefault();
        active.value =
            (active.value + (event.key === 'ArrowDown' ? 1 : -1) + count) %
            count;
    } else if (event.key === 'Enter') {
        const option = options.value[active.value];
        if (!option) return;
        event.preventDefault();
        pick(option);
    } else if (event.key === 'Escape') {
        if (query.value) {
            event.stopPropagation();
            query.value = '';
            search();
        } else if (model.value && changing.value) {
            event.stopPropagation();
            cancelChange();
        }
    }
}
</script>

<template>
    <div class="portal-customer" :data-layout="layout ?? 'card'">
        <template v-if="!searching && model">
            <div class="portal-customer-current">
                <span
                    class="portal-customer-avatar"
                    :data-fallback="isFallback || undefined"
                    aria-hidden="true"
                    ><UserRound v-if="isFallback" class="size-5" /><template
                        v-else
                        >{{ initials(model) }}</template
                    ></span
                >
                <div class="portal-customer-info">
                    <p class="portal-customer-name">{{ title(model) }}</p>
                    <p class="portal-customer-meta">
                        {{
                            details(model) ||
                            (isFallback
                                ? 'Venta de mostrador'
                                : 'Sin datos de contacto')
                        }}
                    </p>
                </div>
                <div class="portal-customer-actions">
                    <Button
                        v-if="editable && !isFallback"
                        variant="outline"
                        type="button"
                        @click="open(customerModal(model.id), $event)"
                        ><Pencil class="size-4" aria-hidden="true" />Editar
                        cliente</Button
                    >
                    <Button variant="outline" type="button" @click="startChange"
                        ><Repeat2
                            class="size-4"
                            aria-hidden="true"
                        />Cambiar</Button
                    >
                </div>
            </div>
            <dl
                v-if="model.kind === 'registrado' && layout !== 'bar'"
                class="portal-customer-fiscal"
            >
                <div>
                    <dt>RFC</dt>
                    <dd>{{ model.rfc }}</dd>
                </div>
                <div>
                    <dt>Razón social</dt>
                    <dd>{{ model.legal_name }}</dd>
                </div>
                <div>
                    <dt>Dirección</dt>
                    <dd>
                        {{
                            customerAddress(model) || 'Sin dirección registrada'
                        }}
                    </dd>
                </div>
            </dl>
        </template>
        <div v-else class="portal-customer-search">
            <div class="portal-customer-field">
                <Search
                    class="portal-customer-field-icon size-4"
                    aria-hidden="true"
                />
                <Input
                    ref="input"
                    v-model="query"
                    role="combobox"
                    autocomplete="off"
                    spellcheck="false"
                    :aria-expanded="expanded"
                    :aria-controls="`${uid}-list`"
                    :aria-activedescendant="
                        expanded ? `${uid}-option-${active}` : undefined
                    "
                    aria-label="Buscar cliente por empresa, nombre, RFC o WhatsApp"
                    placeholder="Buscar cliente: nombre, empresa, RFC o WhatsApp"
                    @input="search"
                    @focus="focused = true"
                    @blur="focused = false"
                    @keydown="keydown"
                />
                <LoaderCircle
                    v-if="loading"
                    class="portal-customer-field-spinner size-4"
                    aria-hidden="true"
                />
                <Transition name="portal-dropdown">
                    <ul
                        v-if="expanded"
                        :id="`${uid}-list`"
                        role="listbox"
                        aria-label="Clientes"
                        class="portal-customer-results"
                        @pointerdown.prevent
                    >
                        <li
                            v-for="(option, index) in options"
                            :id="`${uid}-option-${index}`"
                            :key="
                                option.type === 'new'
                                    ? 'new'
                                    : option.customer.id
                            "
                            role="option"
                            :aria-selected="active === index"
                            :data-active="active === index || undefined"
                            :data-new="option.type === 'new' || undefined"
                            @pointerenter="active = index"
                            @click="pick(option, $event)"
                        >
                            <template v-if="option.type === 'customer'">
                                <span
                                    class="portal-customer-avatar"
                                    aria-hidden="true"
                                    ><UserRound
                                        v-if="
                                            option.customer.id === fallback?.id
                                        "
                                        class="size-4"
                                    /><template v-else>{{
                                        initials(option.customer)
                                    }}</template></span
                                >
                                <span class="min-w-0">
                                    <span class="portal-customer-name">{{
                                        title(option.customer)
                                    }}</span>
                                    <span class="portal-customer-meta">{{
                                        details(option.customer) ||
                                        (option.customer.id === fallback?.id
                                            ? 'Venta de mostrador'
                                            : '')
                                    }}</span>
                                </span>
                            </template>
                            <template v-else>
                                <span
                                    class="portal-customer-avatar"
                                    aria-hidden="true"
                                    ><UserPlus class="size-4"
                                /></span>
                                <span class="portal-customer-name"
                                    >Registrar «{{ term }}» como cliente
                                    nuevo</span
                                >
                            </template>
                        </li>
                    </ul>
                </Transition>
            </div>
            <Button
                variant="outline"
                type="button"
                @click="open(customerModal(), $event)"
                ><UserPlus class="size-4" aria-hidden="true" />Nuevo
                cliente</Button
            >
            <Button
                v-if="model && changing"
                variant="ghost"
                type="button"
                @click="cancelChange"
                >Cancelar</Button
            >
        </div>
        <p
            v-if="searching && searchError && !loading"
            role="status"
            class="portal-customer-status"
        >
            {{ searchError }}
        </p>
        <p v-if="error" role="alert" class="text-sm text-destructive">
            {{ error }}
        </p>
    </div>
</template>
