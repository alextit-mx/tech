import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { IDBFactory } from 'fake-indexeddb';
import {
    HttpError,
    isNetworkError,
    jsonRequest,
    localSearch,
    OfflineStore,
    offlineRef,
    randomToken,
    saleUuid,
    syncOutbox,
} from './offline';
import { catalog, draft } from './offline.fixture';

beforeEach(() => {
    vi.stubGlobal('window', { dispatchEvent: vi.fn() });
    vi.stubGlobal('document', { cookie: 'XSRF-TOKEN=prueba' });
});
afterEach(() => {
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

describe('bandeja local por usuario', () => {
    it('confirma la escritura, conserva al reabrir y aísla usuarios', async () => {
        const factory = new IDBFactory();
        const store = new OfflineStore(1, factory);
        const sale = draft();
        await store.save(sale);
        expect(await new OfflineStore(1, factory).list()).toEqual([sale]);
        expect(await new OfflineStore(2, factory).list()).toEqual([]);
        await expect(new OfflineStore(2, factory).save(sale)).rejects.toThrow(
            'otro usuario',
        );
        await expect(store.save(sale)).rejects.toThrow();
        expect(await store.list()).toHaveLength(1);
        await store.saveCatalog(catalog);
        expect(await new OfflineStore(1, factory).catalog()).toEqual(catalog);
    });
    it('no borra sin confirmación inequívoca ni ante error de negocio', async () => {
        const store = new OfflineStore(1, new IDBFactory());
        const sale = draft();
        await store.save(sale);
        await store.confirm({ client_uuid: sale.client_uuid });
        await store.confirm({ client_uuid: sale.client_uuid, folio: 'VTA-1' });
        await store.confirm({
            client_uuid: sale.client_uuid,
            folio: 'VTA-1',
            id: 1,
            error: 'No guardada',
        });
        expect(await store.list()).toHaveLength(1);
        await syncOutbox(store, async () => ({
            results: [
                { client_uuid: sale.client_uuid, error: 'Pagos incompletos' },
            ],
        }));
        expect((await store.list())[0]).toMatchObject({
            state: 'con error',
            error: 'Pagos incompletos',
        });
        await syncOutbox(store, async () => ({ results: [] }));
        expect((await store.list())[0]).toMatchObject({
            state: 'con error',
            error: 'El servidor no confirmó la venta. Reintenta.',
        });
    });
    it('reintenta exactamente el mismo UUID tras perder respuesta y borra solo lo confirmado', async () => {
        const store = new OfflineStore(1, new IDBFactory());
        const sale = draft();
        await store.save(sale);
        const sent: string[] = [];
        await expect(
            syncOutbox(store, async (rows) => {
                sent.push(rows[0].client_uuid);
                throw new TypeError('Sin respuesta');
            }),
        ).rejects.toThrow();
        expect((await store.list())[0].state).toBe('pendiente');
        await syncOutbox(store, async (rows) => {
            sent.push(rows[0].client_uuid);
            return {
                results: [
                    {
                        client_uuid: rows[0].client_uuid,
                        folio: 'VTA-2026-0001',
                        id: 1,
                    },
                ],
            };
        });
        expect(sent).toEqual([sale.client_uuid, sale.client_uuid]);
        expect(await store.list()).toEqual([]);
    });
    it.each([401, 419])(
        'conserva todas las ventas si expira la sesión (%s)',
        async (status) => {
            const store = new OfflineStore(1, new IDBFactory());
            await store.save(draft());
            await store.save(draft());
            await expect(
                syncOutbox(store, async () => {
                    throw new HttpError(status);
                }),
            ).rejects.toMatchObject({ status });
            expect(await store.list()).toHaveLength(2);
        },
    );
});
describe('catálogo y conexión', () => {
    it('SKU/GTIN exactos y texto por marca, modelo y descripción', () => {
        expect(
            localSearch(catalog, 'ram-16', true).map((p) => p.product_id),
        ).toEqual([1]);
        expect(localSearch(catalog, '7501234567890', true)).toHaveLength(1);
        expect(localSearch(catalog, 'RAM-1', true)).toEqual([]);
        expect(localSearch(catalog, 'KINGSTON fury ddr5')).toHaveLength(1);
        expect(localSearch(catalog, 'memoria')).toHaveLength(2);
        expect(localSearch(catalog, '')).toEqual([]);
    });
    it('encuentra el modelo exacto sin mayúsculas, acentos, espacios, puntos ni guiones', () => {
        const products = [
            { ...catalog.products[0], model: 'Fúry DDR5-16.GB' },
            catalog.products[1],
        ];
        for (const query of ['furyddr516gb', ' FURY DDR5-16.GB ']) {
            expect(
                localSearch({ ...catalog, products }, query, true).map(
                    (p) => p.product_id,
                ),
            ).toEqual([1]);
        }
        expect(
            localSearch({ ...catalog, products }, 'furyddr516', true),
        ).toEqual([]);
        expect(
            localSearch(catalog, 'ram16', true).map((p) => p.product_id),
        ).toEqual([1]);
    });
    it('solo clasifica red o tiempo agotado como pérdida de conexión', () => {
        expect(isNetworkError(new TypeError('Failed to fetch'))).toBe(true);
        expect(isNetworkError(new DOMException('timeout', 'AbortError'))).toBe(
            true,
        );
        expect(
            isNetworkError(new DOMException('timeout', 'TimeoutError')),
        ).toBe(true);
        for (const status of [401, 403, 419, 422, 500])
            expect(isNetworkError(new HttpError(status))).toBe(false);
        expect(isNetworkError(new Error('Otro error'))).toBe(false);
    });
    it('mantiene errores HTTP y aborta solicitudes sin respuesta', async () => {
        const fetcher = vi.fn<typeof fetch>().mockResolvedValue(
            new Response(
                JSON.stringify({
                    message: 'Validación',
                    errors: { payments: ['No alcanza'] },
                }),
                { status: 422 },
            ),
        );
        await expect(jsonRequest('/ventas', {}, fetcher)).rejects.toMatchObject(
            { status: 422 },
        );
        vi.useFakeTimers();
        const wait = vi
            .fn<typeof fetch>()
            .mockImplementation(
                (_url, options) =>
                    new Promise((_resolve, reject) =>
                        options?.signal?.addEventListener('abort', () =>
                            reject(new DOMException('timeout', 'AbortError')),
                        ),
                    ),
            );
        const request = jsonRequest('/ventas', {}, wait);
        const assertion = expect(request).rejects.toMatchObject({
            name: 'AbortError',
        });
        await vi.advanceTimersByTimeAsync(15_000);
        await assertion;
    });
    it('genera referencias y tokens seguros con el formato acordado', () => {
        expect(offlineRef(new Date(2026, 10, 11))).toMatch(
            /^SC-261111-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{6}$/,
        );
        expect(randomToken()).toMatch(
            /^[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{40}$/,
        );
        expect(saleUuid()).toMatch(
            /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/,
        );
    });
});
