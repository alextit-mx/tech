<script setup lang="ts">
import CustomerFields from '@/components/CustomerFields.vue';
import ModalActions from '@/components/portal/modal/ModalActions.vue';
import ModalFormError from '@/components/portal/modal/ModalFormError.vue';
import { emptyCustomer } from '@/lib/customers';
import type {
    CustomerData,
    PickedCustomer,
    SatCatalogs,
} from '@/lib/customers';
import { store, update } from '@/routes/admin/customers';
import { useModalForm } from '@/composables/useModalForm';

const props = defineProps<{
    initialName?: string;
    customer?: PickedCustomer;
    sat: SatCatalogs;
}>();
const defaults = emptyCustomer();
const { form, message, send, controls } = useModalForm(
    Object.fromEntries(
        Object.entries(defaults).map(([key, fallback]) => [
            key,
            props.customer?.[key as keyof PickedCustomer] ??
                (key === 'name' ? (props.initialName ?? fallback) : fallback),
        ]),
    ) as CustomerData,
);
function save() {
    void send(
        props.customer ? 'PATCH' : 'POST',
        props.customer ? update.url(props.customer.id) : store.url(),
    );
}
controls(save);
</script>

<template>
    <form class="space-y-4" novalidate @submit.prevent="save">
        <CustomerFields :model-value="form" :sat="sat" :errors="form.errors" />
        <ModalFormError :message="message" />
        <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">
            Guardar
        </button>
    </form>
    <ModalActions
        label="Guardar cliente"
        :processing="form.processing"
        @submit="save"
    />
</template>
