<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import InputError from '@/components/InputError.vue';
import { open } from '@/routes/admin/cash';
const form = useForm({ opening_amount: '' });
</script>
<template>
    <form
        class="max-w-md space-y-4 rounded-xl border p-5"
        @submit.prevent="form.post(open.url(), { preserveScroll: true })"
    >
        <div>
            <h2 class="font-semibold">Abre tu caja</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Registra el fondo inicial para empezar a cobrar.
            </p>
        </div>
        <label class="grid gap-2 text-sm"
            >Fondo inicial en efectivo (MXN)<Input
                v-model="form.opening_amount"
                type="number"
                min="0"
                step="0.01"
                required
                autofocus
        /></label>
        <InputError :message="form.errors.opening_amount" />
        <Button :disabled="form.processing">{{
            form.processing ? 'Abriendo…' : 'Abrir caja'
        }}</Button>
    </form>
</template>
