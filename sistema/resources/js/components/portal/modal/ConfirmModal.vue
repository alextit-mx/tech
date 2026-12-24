<script setup lang="ts">
import { ref } from 'vue';
import { firstError } from '@/lib/http';
import type { HttpResult } from '@/lib/http';
import { useModalEntry } from '@/composables/useModal';
import ModalActions from './ModalActions.vue';

const props = defineProps<{
    label: string;
    danger?: boolean;
    action?: () => Promise<HttpResult<unknown>>;
}>();
const { entry, complete } = useModalEntry();
const processing = ref(false);
const error = ref('');

async function submit() {
    if (processing.value) return;
    processing.value = true;
    try {
        const response = await props.action?.();
        if (response && (!response.ok || response.data === null)) {
            error.value = firstError(response.data);
            return;
        }
        complete(response?.data);
    } finally {
        processing.value = false;
    }
}
if (entry) {
    entry.busy = () => processing.value;
    entry.submit = submit;
}
</script>

<template>
    <p v-if="error" class="text-destructive" role="alert">{{ error }}</p>
    <ModalActions
        :label="label"
        :danger="danger"
        :processing="processing"
        @submit="submit"
    />
</template>
