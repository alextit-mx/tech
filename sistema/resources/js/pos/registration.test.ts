import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { registerPosWorker } from './serviceWorker';

const savedAt = '2026-11-11T15:30:00.000Z';
let reply: unknown;
let onmessage: ((event: { data: unknown }) => void) | undefined;
let close: ReturnType<typeof vi.fn>;
let register: ReturnType<typeof vi.fn>;
let getRegistrations: ReturnType<typeof vi.fn>;
let match: ReturnType<typeof vi.fn>;
let catalog: ReturnType<typeof vi.fn<() => Promise<unknown>>>;
let persist: ReturnType<typeof vi.fn>;
let worker: {
    state: string;
    postMessage: ReturnType<typeof vi.fn>;
    addEventListener: ReturnType<typeof vi.fn>;
    removeEventListener: ReturnType<typeof vi.fn>;
};

beforeEach(() => {
    vi.useFakeTimers();
    reply = { ok: true, savedAt };
    onmessage = undefined;
    close = vi.fn();
    worker = {
        state: 'activated',
        postMessage: vi.fn(() => {
            if (reply) onmessage?.({ data: reply });
        }),
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    };
    register = vi.fn().mockResolvedValue({ active: worker });
    getRegistrations = vi.fn().mockResolvedValue([]);
    persist = vi.fn().mockResolvedValue(false);
    match = vi.fn().mockResolvedValue(new Response('<html>'));
    catalog = vi.fn().mockResolvedValue({ products: [] });
    vi.stubGlobal('window', { isSecureContext: true });
    vi.stubGlobal('navigator', {
        serviceWorker: {
            register,
            getRegistrations,
        },
        storage: { persist },
    });
    vi.stubGlobal('caches', { open: vi.fn().mockResolvedValue({ match }) });
    vi.stubGlobal(
        'MessageChannel',
        class {
            port1 = {
                set onmessage(value: typeof onmessage) {
                    onmessage = value;
                },
                close,
            };
            port2 = { close };
        },
    );
    vi.spyOn(console, 'warn').mockImplementation(() => {});
});
afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
});

describe('preparación verificable del punto de venta', () => {
    it('informa preparando y solo confirma listo tras leer ambas copias', async () => {
        const report = vi.fn();
        expect(await registerPosWorker(catalog, report)).toEqual({
            state: 'listo',
            savedAt,
        });
        expect(report.mock.calls).toEqual([
            [{ state: 'preparando' }],
            [{ state: 'listo', savedAt }],
        ]);
        expect(match).toHaveBeenCalledWith('/admin/punto-de-venta');
        expect(catalog).toHaveBeenCalledOnce();
        expect(worker.postMessage).toHaveBeenCalledWith(
            { type: 'POS_PREPARE', canSell: true },
            [expect.anything()],
        );
        expect(persist).toHaveBeenCalledOnce();
        expect(close).toHaveBeenCalledTimes(2);
    });
    it.each([
        ['soporte', 'navegador sin soporte'],
        ['seguridad', 'conexión no segura'],
        ['registro', 'registro rechazado (SecurityError: acceso denegado)'],
        [
            'recurso',
            'No se pudo guardar el recurso https://techcomputer.test/build/assets/app-12345678.js',
        ],
        ['almacenamiento', 'almacenamiento bloqueado: acceso denegado'],
        [
            'página',
            'almacenamiento bloqueado: no existe la copia de /admin/punto-de-venta',
        ],
        [
            'catálogo',
            'almacenamiento bloqueado: no hay instantánea del catálogo en IndexedDB',
        ],
    ])('explica el fallo de %s', async (kind, reason) => {
        if (kind === 'soporte') vi.stubGlobal('navigator', {});
        if (kind === 'seguridad')
            vi.stubGlobal('window', { isSecureContext: false });
        if (kind === 'registro')
            register.mockRejectedValue(
                new DOMException('acceso denegado', 'SecurityError'),
            );
        if (kind === 'recurso') reply = { ok: false, reason };
        if (kind === 'almacenamiento')
            catalog.mockRejectedValue(new Error('acceso denegado'));
        if (kind === 'página') match.mockResolvedValue(undefined);
        if (kind === 'catálogo') catalog.mockResolvedValue(undefined);
        expect(await registerPosWorker(catalog)).toEqual({
            state: 'no disponible',
            reason,
        });
        expect(console.warn).toHaveBeenCalledWith(
            '[POS sin internet]',
            expect.anything(),
        );
    });
    it('termina después de 20 segundos sin respuesta del canal', async () => {
        reply = undefined;
        const result = registerPosWorker(catalog);
        await vi.advanceTimersByTimeAsync(20_000);
        expect(await result).toEqual({
            state: 'no disponible',
            reason: 'la preparación no terminó',
        });
        expect(close).toHaveBeenCalledTimes(2);
    });
    it('registra el scope amplio antes de desregistrar el anterior y conserva registros ajenos', async () => {
        const previous = {
            scope: 'https://techcomputer.test/admin/punto-de-venta',
            unregister: vi.fn().mockResolvedValue(true),
        };
        const previousWithSlash = {
            scope: 'https://techcomputer.test/admin/punto-de-venta/',
            unregister: vi.fn().mockResolvedValue(true),
        };
        const previousPortal = {
            scope: 'https://techcomputer.test/admin/',
            unregister: vi.fn().mockResolvedValue(true),
        };
        const current = {
            scope: 'https://techcomputer.test/admin',
            unregister: vi.fn(),
        };
        const unrelated = {
            scope: 'https://techcomputer.test/other/',
            unregister: vi.fn(),
        };
        getRegistrations.mockResolvedValue([
            previous,
            previousWithSlash,
            previousPortal,
            current,
            unrelated,
        ] as unknown as ServiceWorkerRegistration[]);
        await registerPosWorker(catalog);
        expect(register).toHaveBeenCalledWith('/pos-sw.js', {
            scope: '/admin',
            type: 'module',
            updateViaCache: 'none',
        });
        expect(previous.unregister).toHaveBeenCalledOnce();
        expect(previousWithSlash.unregister).toHaveBeenCalledOnce();
        expect(previous.unregister.mock.invocationCallOrder[0]).toBeGreaterThan(
            register.mock.invocationCallOrder[0],
        );
        expect(previousPortal.unregister).toHaveBeenCalledOnce();
        expect(
            previousPortal.unregister.mock.invocationCallOrder[0],
        ).toBeGreaterThan(register.mock.invocationCallOrder[0]);
        expect(current.unregister).not.toHaveBeenCalled();
        expect(unrelated.unregister).not.toHaveBeenCalled();
    });
    it('prepara solo consulta sin el permiso de vender', async () => {
        expect((await registerPosWorker(catalog, undefined, false)).state).toBe(
            'listo',
        );
        expect(catalog).not.toHaveBeenCalled();
        expect(match).toHaveBeenCalledWith('/admin/consulta');
        expect(worker.postMessage).toHaveBeenCalledWith(
            { type: 'POS_PREPARE', canSell: false },
            [expect.anything()],
        );
    });
    it('limita también la espera de activación', async () => {
        worker.state = 'installing';
        const result = registerPosWorker(catalog);
        await vi.advanceTimersByTimeAsync(20_000);
        expect(await result).toEqual({
            state: 'no disponible',
            reason: 'la preparación no terminó',
        });
        expect(worker.removeEventListener).toHaveBeenCalled();
    });
    it('continúa si la persistencia no responde o se rechaza', async () => {
        persist.mockReturnValue(new Promise(() => {}));
        expect((await registerPosWorker(catalog)).state).toBe('listo');
        persist.mockRejectedValue(new Error('persistencia rechazada'));
        expect((await registerPosWorker(catalog)).state).toBe('listo');
    });
});
