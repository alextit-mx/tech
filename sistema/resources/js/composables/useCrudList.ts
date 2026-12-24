import { router } from '@inertiajs/vue3';
import { onUnmounted, reactive, ref } from 'vue';
import { notify } from '@/portal/notify';
import { useModal } from '@/composables/useModal';
import { firstError, http } from '@/lib/http';

export function useCrudList(only: string[]) {
    const { active: modalOpen } = useModal();
    const changed = ref<number | null>(null);
    const pending = reactive(new Set<number>());
    let timer: ReturnType<typeof setTimeout> | undefined;

    onUnmounted(() => window.clearTimeout(timer));

    function refresh(id?: number, message?: string) {
        if (message) notify.success(message);
        if (id) {
            window.clearTimeout(timer);
            changed.value = Number(id);
        }
        function updateFailed() {
            notify.error(
                'No se pudo actualizar la lista. Vuelve a intentar la consulta.',
            );
            return false;
        }
        return new Promise<void>((resolve) => {
            router.reload({
                only,
                preserveUrl: modalOpen(),
                onHttpException: updateFailed,
                onNetworkError: updateFailed,
                onFinish: () => {
                    if (id && changed.value === Number(id)) {
                        window.clearTimeout(timer);
                        timer = setTimeout(() => (changed.value = null), 1300);
                    }
                    resolve();
                },
            });
        });
    }

    async function quick(
        id: number,
        method: 'POST' | 'PATCH',
        url: string,
        values?: Record<string, unknown>,
        optimistic?: () => () => void,
    ) {
        if (pending.has(id)) return;
        pending.add(id);
        const rollback = optimistic?.();
        try {
            const result = await http(method, url, values);
            if (!result.ok || result.data === null) {
                rollback?.();
                notify.error(firstError(result.data));
                return;
            }
            await refresh(id);
        } finally {
            pending.delete(id);
        }
    }

    return { refresh, changed, pending, quick };
}
