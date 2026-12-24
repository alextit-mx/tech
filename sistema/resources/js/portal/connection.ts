export type ConnectionStatus = 'online' | 'offline' | 'restored';
type ConnectionOptions = {
    available: () => boolean;
    visible: () => boolean;
    ping: (signal: AbortSignal) => Promise<boolean>;
    change: (state: ConnectionStatus, previous: ConnectionStatus) => void;
    verified: () => void;
    cached: boolean;
};

export function createConnection(options: ConnectionOptions) {
    let state: ConnectionStatus =
        options.cached || !options.available() ? 'offline' : 'online';
    let request: AbortController | undefined;
    let restored: ReturnType<typeof setTimeout>;

    function set(next: ConnectionStatus) {
        if (state === next) return;
        const previous = state;
        state = next;
        clearTimeout(restored);
        if (next === 'restored')
            restored = setTimeout(() => set('online'), 3000);
        options.change(next, previous);
    }

    function disconnected() {
        request?.abort();
        request = undefined;
        set('offline');
    }

    async function check(verifyWork = true) {
        if (!options.available()) {
            disconnected();
            return;
        }
        if (!options.visible() || request) return;

        const current = new AbortController();
        request = current;
        const timeout = setTimeout(() => current.abort(), 5000);
        try {
            const online = await options.ping(current.signal);
            if (request !== current) return;
            if (online && options.available()) {
                if (state === 'offline') set('restored');
                if (verifyWork) options.verified();
            } else set('offline');
        } catch {
            if (request === current) set('offline');
        } finally {
            clearTimeout(timeout);
            if (request === current) request = undefined;
        }
    }

    return {
        status: () => state,
        check,
        disconnected,
        networkError() {
            void check(false);
        },
        stop() {
            request?.abort();
            request = undefined;
            clearTimeout(restored);
        },
    };
}

export function reportNetworkError() {
    if (typeof window !== 'undefined')
        window.dispatchEvent(new Event('portal-network-error'));
}
