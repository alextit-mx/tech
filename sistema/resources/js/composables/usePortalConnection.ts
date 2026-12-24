import { router } from '@inertiajs/vue3';
import {
    computed,
    inject,
    onBeforeUnmount,
    onMounted,
    ref,
    shallowRef,
} from 'vue';
import type { InjectionKey } from 'vue';
import { detectAgent, printerLabel } from '@/pos/printer';
import type { AgentStatus } from '@/pos/printer';
import { createConnection } from '@/portal/connection';
import { playSound } from '@/portal/sound';

type PendingGroup = {
    label: string;
    count: () => number;
    uploading: () => number;
    upload: () => Promise<void>;
    issue?: () => string;
    errors?: () => { id: string; label: string; text: string }[];
};

const key: InjectionKey<ReturnType<typeof createPortalConnection>> =
    Symbol('portal connection');

export function createPortalConnection() {
    const cached = !!document.querySelector('meta[name="pos-offline"]');
    const groups = shallowRef<PendingGroup[]>([]);
    const agent = shallowRef<AgentStatus | null>(null);
    const agentLoading = ref(false);
    const printerStatus = computed(() =>
        agentLoading.value
            ? 'Buscando agente de impresión…'
            : printerLabel(agent.value),
    );
    let checked: (() => void) | undefined;
    const connection = createConnection({
        cached,
        available: () => navigator.onLine,
        visible: () => document.visibilityState === 'visible',
        ping: async (signal) => {
            const response = await fetch('/up', {
                method: 'HEAD',
                cache: 'no-store',
                signal,
            });
            return response.ok && !response.redirected;
        },
        change(next) {
            status.value = next;
            if (next === 'offline' || next === 'restored')
                playSound(next === 'offline' ? 'offline' : 'online');
        },
        verified: () => checked?.(),
    });
    const status = ref(connection.status());
    const offline = computed(() => status.value === 'offline');
    const pending = computed(() =>
        groups.value.reduce((sum, group) => sum + group.count(), 0),
    );
    const uploading = computed(() =>
        groups.value.reduce((sum, group) => sum + group.uploading(), 0),
    );

    async function refreshAgent() {
        if (agentLoading.value) return;
        agentLoading.value = true;
        try {
            agent.value = await detectAgent();
        } finally {
            agentLoading.value = false;
        }
    }

    const upload = async () => {
        if (offline.value || uploading.value) return;
        await Promise.all(
            groups.value
                .filter((group) => group.count())
                .map((group) => group.upload()),
        );
    };
    const probe = () => void connection.check();
    const visibility = () => {
        if (document.visibilityState === 'visible') probe();
    };
    const networkError = () => connection.networkError();
    let timer: ReturnType<typeof setInterval>;
    let stopNetwork: (() => void) | undefined;
    onMounted(() => {
        checked = () => void upload();
        window.addEventListener('online', probe);
        window.addEventListener('offline', connection.disconnected);
        window.addEventListener('portal-network-error', networkError);
        document.addEventListener('visibilitychange', visibility);
        stopNetwork = router.on('networkError', networkError);
        timer = setInterval(probe, 30_000);
        probe();
    });
    onBeforeUnmount(() => {
        connection.stop();
        clearInterval(timer);
        window.removeEventListener('online', probe);
        window.removeEventListener('offline', connection.disconnected);
        window.removeEventListener('portal-network-error', networkError);
        document.removeEventListener('visibilitychange', visibility);
        stopNetwork?.();
    });

    return {
        cached,
        status,
        offline,
        groups,
        pending,
        uploading,
        upload,
        agent,
        printerStatus,
        refreshAgent,
        register: (group: PendingGroup) => {
            groups.value = [...groups.value, group];
        },
    };
}

export const portalConnectionKey = key;

export function usePortalConnection() {
    return inject(key)!;
}
