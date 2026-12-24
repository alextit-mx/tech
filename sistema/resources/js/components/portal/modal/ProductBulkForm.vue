<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import InputError from '@/components/InputError.vue';
import ModalActions from './ModalActions.vue';
import ModalFormError from './ModalFormError.vue';
import { useModalForm } from '@/composables/useModalForm';
import { bulk, bulkUpdate } from '@/routes/admin/products';

const props = defineProps<{
    products: number[];
    categories: { id: number; name: string }[];
    pricing: boolean;
}>();
const { form, message, send, controls } = useModalForm({
    category_id: '',
    percent: '',
});
function save() {
    const product_ids = props.products;
    if (props.pricing) {
        if (!Number(form.percent)) {
            form.setError('percent', 'Escribe un porcentaje distinto de cero.');
            return;
        }
        void send('POST', bulk.url(), { product_ids, percent: form.percent });
        return;
    }
    void send('POST', bulkUpdate.url(), {
        product_ids,
        category_id: form.category_id,
        action: 'category',
    });
}
controls(save);
</script>

<template>
    <form class="space-y-4" novalidate @submit.prevent="save">
        <label v-if="pricing" class="grid gap-2">
            Porcentaje de ajuste
            <Input
                v-model="form.percent"
                name="percent"
                type="number"
                step="any"
                :aria-invalid="!!form.errors.percent"
            />
            <small class="text-muted-foreground"
                >Usa un valor negativo para bajar los precios.</small
            >
            <InputError :message="form.errors.percent" />
        </label>
        <label v-else class="grid gap-2">
            Categoría de destino
            <select
                v-model="form.category_id"
                name="category_id"
                class="rounded-md border border-input bg-card px-3"
                :aria-invalid="!!form.errors.category_id"
            >
                <option value="">Selecciona una categoría</option>
                <option
                    v-for="category in categories"
                    :key="category.id"
                    :value="category.id"
                >
                    {{ category.name }}
                </option>
            </select>
            <InputError :message="form.errors.category_id" />
        </label>
        <ModalFormError :message="message" />
        <Button type="submit" class="sr-only" tabindex="-1" aria-hidden="true"
            >Guardar</Button
        >
    </form>
    <ModalActions
        :label="pricing ? 'Aplicar ajuste de precios' : 'Mover productos'"
        :processing="form.processing"
        @submit="save"
    />
</template>
