import { useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { useModalEntry } from '@/composables/useModal';
import { firstError, http } from '@/lib/http';

type Method = 'POST' | 'PUT' | 'PATCH';
type Payload = FormData | Record<string, unknown>;
type ValidationBody = { errors?: Record<string, string[]> };

export function useModalForm<T extends Record<string, any>>(initial: T) {
    const form = useForm(initial);
    const message = ref('');
    const { entry, complete } = useModalEntry();

    function controls(
        submit: () => void,
        extraDirty?: () => boolean,
        extraBusy?: () => boolean,
    ) {
        if (!entry) return;
        entry.submit = submit;
        entry.busy = () => form.processing || !!extraBusy?.();
        entry.dirty = () => form.isDirty || !!extraDirty?.();
    }

    async function send<R = { id: number }>(
        method: Method,
        url: string,
        payload: Payload = form.data(),
        onSuccess: (result: R) => void = complete,
    ) {
        if (form.processing) return;
        form.processing = true;
        form.clearErrors();
        message.value = '';
        try {
            const response = await http<R & ValidationBody>(
                method,
                url,
                payload,
            );
            if (!response.ok || response.data === null) {
                const errors = Object.fromEntries(
                    Object.entries(response.data?.errors ?? {}).map(
                        ([key, messages]) => [key, messages[0]],
                    ),
                );
                form.setError(errors as typeof form.errors);
                message.value = firstError(response.data);
                await nextTick();
                const dialog = document.querySelector<HTMLElement>(
                    '.portal-modal-card[data-active="true"]',
                );
                const target = dialog?.querySelector<HTMLElement>(
                    '[aria-invalid="true"]',
                );
                if (target?.closest('details'))
                    target.closest('details')!.open = true;
                target?.focus();
                return;
            }
            form.defaults();
            onSuccess(response.data);
        } finally {
            form.processing = false;
        }
    }

    return { form, message, send, controls, complete };
}

export function multipart(data: Record<string, unknown>) {
    const payload = new FormData();
    for (const [key, value] of Object.entries(data)) {
        if (value instanceof File) payload.append(key, value);
        else if (typeof value === 'string') payload.append(key, value);
        else if (typeof value === 'boolean' || typeof value === 'number')
            payload.append(key, String(Number(value)));
    }
    return payload;
}

export async function modalData(url: string) {
    const result = await http<Record<string, unknown>>('GET', url);
    if (!result.ok || !result.data) {
        throw new Error(
            firstError(result.data, 'No se pudo cargar el registro.'),
        );
    }
    return result.data;
}
