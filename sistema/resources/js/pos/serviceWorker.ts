export type PosWorkerStatus =
    | { state: 'preparando' }
    | { state: 'listo'; savedAt: string }
    | { state: 'no disponible'; reason: string };

type Preparation =
    | { ok: true; savedAt: string }
    | { ok: false; reason: string };

export async function registerPosWorker(
    readCatalog: () => Promise<unknown>,
    report: (status: PosWorkerStatus) => void = () => {},
    canSell = true,
): Promise<PosWorkerStatus> {
    const unavailable = (
        reason: string,
        error: unknown = new Error(reason),
    ) => {
        console.warn('[POS sin internet]', error);
        const status: PosWorkerStatus = { state: 'no disponible', reason };
        report(status);
        return status;
    };
    report({ state: 'preparando' });
    if (!('serviceWorker' in navigator))
        return unavailable('navegador sin soporte');
    if (!window.isSecureContext) return unavailable('conexión no segura');
    try {
        // La persistencia es una solicitud opcional y no detiene la preparación.
        void navigator.storage?.persist?.().catch((error) => {
            console.warn('[POS sin internet]', error);
        });
    } catch (error) {
        console.warn('[POS sin internet]', error);
    }
    let timer: ReturnType<typeof setTimeout> | undefined;
    let channel: MessageChannel | undefined;
    let stopWatching: (() => void) | undefined;
    let phase = 'registro';
    let expired = false;
    const checkDeadline = () => {
        if (expired) throw new Error('la preparación no terminó');
    };
    try {
        const timeout = new Promise<never>((_, reject) => {
            timer = setTimeout(() => {
                expired = true;
                reject(new Error('la preparación no terminó'));
            }, 20_000);
        });
        const prepare = async (): Promise<PosWorkerStatus> => {
            const registration = await navigator.serviceWorker.register(
                '/pos-sw.js',
                {
                    scope: '/admin',
                    type: 'module',
                    updateViaCache: 'none',
                },
            );
            checkDeadline();
            const worker =
                registration.active ??
                registration.installing ??
                registration.waiting;
            if (!worker) throw new Error('No se encontró el service worker');
            if (worker.state !== 'activated') {
                await new Promise<void>((resolve, reject) => {
                    const changed = () => {
                        if (worker.state === 'activated') resolve();
                        if (worker.state === 'redundant')
                            reject(new Error('Registro no disponible'));
                    };
                    worker.addEventListener('statechange', changed);
                    stopWatching = () =>
                        worker.removeEventListener('statechange', changed);
                    changed();
                });
            }
            checkDeadline();
            const registrations =
                await navigator.serviceWorker.getRegistrations();
            await Promise.all(
                registrations
                    .filter((old) => {
                        const { pathname } = new URL(old.scope);
                        return (
                            pathname.replace(/\/$/, '') ===
                                '/admin/punto-de-venta' ||
                            pathname === '/admin/'
                        );
                    })
                    .map((old) => old.unregister()),
            );
            phase = 'preparación';
            const result = await new Promise<Preparation>((resolve) => {
                channel = new MessageChannel();
                channel.port1.onmessage = (event: MessageEvent<Preparation>) =>
                    resolve(event.data);
                worker.postMessage({ type: 'POS_PREPARE', canSell }, [
                    channel.port2,
                ]);
            });
            checkDeadline();
            if (!result.ok) throw new Error(result.reason);
            phase = 'almacenamiento';
            const page = await (
                await caches.open('pos-pages-v1')
            ).match(canSell ? '/admin/punto-de-venta' : '/admin/consulta');
            if (!page)
                throw new Error('no existe la copia de /admin/punto-de-venta');
            if (canSell && !(await readCatalog()))
                throw new Error('no hay instantánea del catálogo en IndexedDB');
            if (!Number.isFinite(Date.parse(result.savedAt)))
                throw new Error('la copia no tiene fecha válida');
            return { state: 'listo', savedAt: result.savedAt };
        };
        const status = await Promise.race([prepare(), timeout]);
        report(status);
        return status;
    } catch (error) {
        const detail = error instanceof Error ? error.message : String(error);
        const reason =
            detail === 'la preparación no terminó'
                ? detail
                : phase === 'registro'
                  ? `registro rechazado (${error instanceof Error ? error.name : 'Error'}: ${detail})`
                  : phase === 'almacenamiento'
                    ? `almacenamiento bloqueado: ${detail}`
                    : detail;
        return unavailable(reason, error);
    } finally {
        clearTimeout(timer);
        channel?.port1.close();
        channel?.port2.close();
        stopWatching?.();
    }
}

export async function clearPosCaches() {
    try {
        if ('serviceWorker' in navigator) {
            const registration = await navigator.serviceWorker.getRegistration(
                '/admin/punto-de-venta',
            );
            const worker = registration?.active;
            if (worker) {
                // Evita que una preparación en curso vuelva a guardar después de salir.
                await new Promise<void>((resolve) => {
                    const channel = new MessageChannel();
                    const timeout = setTimeout(() => {
                        channel.port1.close();
                        resolve();
                    }, 1500);
                    channel.port1.onmessage = () => {
                        clearTimeout(timeout);
                        channel.port1.close();
                        resolve();
                    };
                    worker.postMessage({ type: 'POS_LOGOUT' }, [channel.port2]);
                });
            }
        }
    } catch {
        /* Intenta borrar las cachés aunque el service worker no responda. */
    }
    try {
        if (!('caches' in window)) return;
        const keys = await caches.keys();
        await Promise.all(
            keys
                .filter((name) => /^(pos-pages-|pos-assets-)/.test(name))
                .map((name) => caches.delete(name)),
        );
    } catch {
        /* Una falla de almacenamiento no debe impedir cerrar sesión. */
    }
}
