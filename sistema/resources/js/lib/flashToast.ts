import { router } from '@inertiajs/vue3';
import { notify } from '@/portal/notify';
import type { FlashToast } from '@/types/ui';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        notify[data.type](data.message);
    });
}
