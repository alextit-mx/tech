<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import ModalActions from './ModalActions.vue';
import ModalFormError from './ModalFormError.vue';
import { useModalForm } from '@/composables/useModalForm';
import { open, close } from '@/routes/admin/cash';
import { money } from '@/types/pos';

const props = defineProps<{
    closing?: boolean;
    expected?: number | null;
    canClose?: () => Promise<string | undefined>;
}>();
const { form, message, send, controls } = useModalForm({
    opening_amount: '',
    counted_amount: '',
    notes: '',
});
const difference = computed(
    () => Number(form.counted_amount || 0) - (props.expected ?? 0),
);
async function save() {
    if (form.processing) return;
    if (props.closing && props.canClose) {
        form.processing = true;
        try {
            const error = await props.canClose();
            if (error) {
                message.value = error;
                return;
            }
        } finally {
            form.processing = false;
        }
    }
    await send(
        'POST',
        props.closing ? close.url() : open.url(),
        props.closing
            ? { counted_amount: form.counted_amount, notes: form.notes }
            : { opening_amount: form.opening_amount },
    );
}
controls(() => void save());
</script>

<template>
    <form class="grid gap-4" novalidate @submit.prevent="save">
        <template v-if="closing">
            <div
                class="grid grid-cols-2 gap-3 rounded-xl border bg-muted/50 p-4 tabular-nums"
            >
                <p>
                    Efectivo esperado
                    <strong class="block text-lg">{{
                        money(expected ?? 0)
                    }}</strong>
                </p>
                <p>
                    Diferencia
                    <strong class="block text-lg">{{
                        money(difference)
                    }}</strong>
                </p>
            </div>
            <label class="grid gap-1">
                Efectivo contado (MXN)
                <Input
                    v-model="form.counted_amount"
                    name="counted_amount"
                    type="number"
                    min="0"
                    step="0.01"
                    :aria-invalid="!!form.errors.counted_amount"
                />
                <InputError :message="form.errors.counted_amount" />
            </label>
            <label class="grid gap-1">
                Notas del corte
                <Textarea
                    v-model="form.notes"
                    name="notes"
                    :aria-invalid="!!form.errors.notes"
                    rows="3"
                />
                <InputError :message="form.errors.notes" />
            </label>
        </template>
        <label v-else class="grid gap-1">
            Fondo inicial en efectivo (MXN)
            <Input
                v-model="form.opening_amount"
                name="opening_amount"
                type="number"
                min="0"
                step="0.01"
                :aria-invalid="!!form.errors.opening_amount"
            />
            <InputError :message="form.errors.opening_amount" />
        </label>
        <ModalFormError :message="message" />
        <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">
            Guardar
        </button>
    </form>
    <ModalActions
        :label="closing ? 'Guardar corte y cerrar caja' : 'Abrir caja'"
        :processing="form.processing"
        @submit="save"
    />
</template>
