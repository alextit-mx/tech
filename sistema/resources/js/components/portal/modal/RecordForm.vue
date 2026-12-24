<script lang="ts">
export type Field = {
    name: string;
    label: string;
    type?:
        | 'text'
        | 'email'
        | 'password'
        | 'number'
        | 'date'
        | 'file'
        | 'checkbox'
        | 'textarea'
        | 'select';
    options?: { value: string | number | null; label: string }[];
    /** Tipos permitidos en un campo de archivo (por omisión, imágenes). */
    accept?: string;
    hint?: string;
    autocomplete?: string;
    wide?: boolean;
};
</script>

<script setup lang="ts">
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import InputError from '@/components/InputError.vue';
import { multipart, useModalForm } from '@/composables/useModalForm';
import ModalActions from './ModalActions.vue';
import ModalFormError from './ModalFormError.vue';

const props = defineProps<{
    fields: Field[];
    initial: Record<string, any>;
    url: string;
    method: 'POST' | 'PATCH';
    label: string;
    upload?: boolean;
}>();
const { form, message, send, controls } = useModalForm(props.initial);

function save() {
    void send(
        props.method,
        props.url,
        props.upload ? multipart(form.data()) : form.data(),
    );
}
controls(save);
</script>

<template>
    <form class="portal-modal-fields" novalidate @submit.prevent="save">
        <label
            v-for="field in fields"
            :key="field.name"
            :class="{
                'portal-modal-field-wide': field.wide,
                'portal-modal-checkbox': field.type === 'checkbox',
            }"
        >
            <input
                v-if="field.type === 'checkbox'"
                v-model="form[field.name]"
                type="checkbox"
                :name="field.name"
            />
            <span>{{ field.label }}</span>
            <input
                v-if="field.type === 'file'"
                type="file"
                :accept="field.accept ?? 'image/jpeg,image/png,image/webp'"
                :name="field.name"
                :aria-invalid="!!form.errors[field.name]"
                @change="
                    form[field.name] =
                        ($event.target as HTMLInputElement).files?.[0] ?? null
                "
            />
            <Textarea
                v-else-if="field.type === 'textarea'"
                v-model="form[field.name]"
                :name="field.name"
                :aria-invalid="!!form.errors[field.name]"
            />
            <select
                v-else-if="field.type === 'select'"
                v-model="form[field.name]"
                :name="field.name"
                :aria-invalid="!!form.errors[field.name]"
                class="rounded-md border border-input bg-card px-3 text-sm"
            >
                <option
                    v-for="option in field.options"
                    :key="option.value ?? ''"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
            <Input
                v-else-if="field.type !== 'checkbox'"
                v-model="form[field.name]"
                :name="field.name"
                :type="field.type ?? 'text'"
                :autocomplete="field.autocomplete ?? 'off'"
                :aria-invalid="!!form.errors[field.name]"
            />
            <small v-if="field.hint" class="text-muted-foreground">{{
                field.hint
            }}</small>
            <InputError :message="form.errors[field.name]" />
        </label>
        <ModalFormError :message="message" class="portal-modal-field-wide" />
        <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">
            Guardar
        </button>
    </form>
    <ModalActions :label="label" :processing="form.processing" @submit="save" />
</template>
