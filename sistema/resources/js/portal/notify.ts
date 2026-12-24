import { toast } from 'vue-sonner';
import type { ExternalToast } from 'vue-sonner';
import { modalToastTarget } from '@/composables/useModal';
import { playSound } from './sound';
import type { PortalSound } from './sound';

type NoticeKind = 'success' | 'error' | 'warning' | 'info';
type NoticeOptions = ExternalToast & { sound?: PortalSound | false };

function notifyWith(kind: NoticeKind, defaultSound?: PortalSound) {
    return (
        message: string,
        { sound = defaultSound, ...options }: NoticeOptions = {},
    ) => {
        if (sound) playSound(sound);
        // Cada aviso fija su esquina al crearse: con un modal abierto va abajo a la
        // izquierda (no tapa los botones del modal). Si dependiera de la posición del
        // Toaster, vue-sonner lo desmontaría y borraría al abrirse o cerrarse un modal.
        return toast[kind](message, {
            position: modalToastTarget.value ? 'bottom-left' : 'bottom-right',
            ...options,
        });
    };
}

export const notify = {
    success: notifyWith('success', 'success'),
    error: notifyWith('error', 'error'),
    warning: notifyWith('warning', 'warning'),
    info: notifyWith('info'),
    dismiss: toast.dismiss,
};
