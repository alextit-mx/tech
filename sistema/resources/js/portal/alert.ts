import AlertNotice from '@/components/portal/modal/AlertNotice.vue';
import { useModal } from '@/composables/useModal';
import { createAlertQueue } from './alertQueue';
import { playSound } from './sound';
import type { PortalSound } from './sound';

export type AlertTone = 'success' | 'error' | 'warning' | 'offline';
export type AlertButton = {
    id: string;
    label: string;
    keepOpen?: boolean;
    run?: () => void | Promise<void>;
};
export type AlertOptions = {
    text?: string;
    buttons?: [AlertButton, AlertButton?, AlertButton?];
    duration?: number;
    sound?: PortalSound | false;
    tone?: AlertTone;
    facts?: { label: string; value: string; prominent?: boolean }[];
};

type Notice = AlertOptions & { title: string; tone: AlertTone };
const enqueue = createAlertQueue<Notice, string | undefined>(
    (notice, settle) => {
        let action: string | undefined;
        useModal().open({
            title: notice.title,
            description: notice.text,
            tone: notice.tone,
            size: 'small',
            component: AlertNotice,
            props: {
                buttons: notice.buttons ?? [{ id: 'accept', label: 'Aceptar' }],
                duration: notice.duration,
                facts: notice.facts,
                select: (id: string) => {
                    action = id;
                },
            },
            onClosed: () => settle(action),
        });
        const sound = notice.sound ?? notice.tone;
        if (sound) playSound(sound);
    },
);

export const alert = {
    success: (title: string, options?: AlertOptions) =>
        enqueue({ title, tone: 'success', ...options }),
    error: (title: string, options?: AlertOptions) =>
        enqueue({ title, tone: 'error', ...options }),
    warning: (title: string, options?: AlertOptions) =>
        enqueue({ title, tone: 'warning', ...options }),
    async confirm(title: string, options?: AlertOptions) {
        return (
            (await enqueue({
                title,
                tone: 'warning',
                buttons: [
                    { id: 'accept', label: 'Confirmar' },
                    { id: 'cancel', label: 'Cancelar' },
                ],
                ...options,
            })) === 'accept'
        );
    },
};
