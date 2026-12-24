import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { IDBFactory } from 'fake-indexeddb';
import {
    FRESH_FOR,
    InquiryStore,
    isFresh,
    searchLocal,
    clearInquiryData,
} from './offline';
import type { InquiryData } from './offline';
import { OfflineStore } from '../pos/offline';
import { draft } from '../pos/offline.fixture';

const snapshot = (time = Date.now()): InquiryData => ({
    generated_at: new Date(time).toISOString(),
    products: [],
    customers: [],
    quotes: [],
    sales: [],
});
beforeEach(() => {
    vi.stubGlobal('window', { dispatchEvent: vi.fn() });
});
afterEach(() => {
    vi.unstubAllGlobals();
});

describe('consulta local', () => {
    it('busca palabras sin acentos ni diferencias entre mayúsculas y minúsculas, incluso en partidas', () => {
        const rows = [
            {
                name: 'José Álvarez',
                items: [{ description: 'MEMÓRIA rápida' }],
            },
            { name: 'Ana' },
        ];
        expect(searchLocal(rows, 'JOSE memoria')).toEqual([rows[0]]);
        expect(searchLocal(rows, '  álVAREZ   RÁPIDA ')).toEqual([rows[0]]);
        expect(searchLocal(rows, '')).toEqual(rows);
        expect(searchLocal(rows, 'sin coincidencia')).toEqual([]);
    });
    it('no descarga una copia reciente y renueva al cumplir 15 minutos', async () => {
        const store = new InquiryStore(1, new IDBFactory());
        const now = Date.now();
        const download = vi.fn(async () => snapshot(now));
        expect(await store.refresh(download, now)).toBe(true);
        expect(await store.refresh(download, now + FRESH_FOR - 1)).toBe(false);
        expect(download).toHaveBeenCalledTimes(1);
        expect(await store.refresh(download, now + FRESH_FOR)).toBe(true);
        expect(download).toHaveBeenCalledTimes(2);
        expect(isFresh(undefined)).toBe(false);
        expect(isFresh(snapshot(now + 1000), now)).toBe(false);
    });
    it('serializa descargas entre pestañas aun sin Web Locks y aísla usuarios', async () => {
        const factory = new IDBFactory();
        const first = new InquiryStore(1, factory);
        const second = new InquiryStore(1, factory);
        const download = vi.fn(async () => snapshot());
        expect(
            (
                await Promise.all([
                    first.refresh(download),
                    second.refresh(download),
                ])
            ).sort(),
        ).toEqual([false, true]);
        expect(download).toHaveBeenCalledTimes(1);
        expect(await second.read()).toEqual(await first.read());
        expect(await new InquiryStore(2, factory).read()).toBeUndefined();
    });
    it('libera el bloqueo ante errores y conserva los datos anteriores', async () => {
        const store = new InquiryStore(1, new IDBFactory());
        const now = Date.now();
        const data = snapshot(now - FRESH_FOR);
        await store.refresh(async () => data, now - FRESH_FOR);
        await expect(
            store.refresh(async () => {
                throw new TypeError('Sin red');
            }, now),
        ).rejects.toThrow('Sin red');
        expect(await store.read()).toEqual(data);
        expect(await store.refresh(async () => snapshot(now), now)).toBe(true);
    });
    it('cerrar sesión borra la consulta, invalida descargas en curso y conserva la bandeja del POS', async () => {
        const factory = new IDBFactory();
        const pos = new OfflineStore(1, factory);
        const store = new InquiryStore(1, factory);
        const otherUser = new InquiryStore(2, factory);
        const pendingSale = draft();
        await pos.save(pendingSale);
        await otherUser.refresh(async () => snapshot());
        await store.refresh(async () => snapshot());
        await clearInquiryData(1, factory);
        let complete!: (data: InquiryData) => void;
        let started!: () => void;
        const starting = new Promise<void>((resolve) => {
            started = resolve;
        });
        const pending = store.refresh(() => {
            started();
            return new Promise((resolve) => {
                complete = resolve;
            });
        });
        await starting;
        await clearInquiryData(1, factory);
        complete(snapshot());
        expect(await pending).toBe(false);
        expect(await store.read()).toBeUndefined();
        expect(await pos.list()).toEqual([pendingSale]);
        expect(await otherUser.read()).toBeDefined();
    });
});
