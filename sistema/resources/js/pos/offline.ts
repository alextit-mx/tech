import { reportNetworkError } from '../portal/connection';
import type { SaleLine, Payment } from '../types/pos';

export interface Catalog {
    generated_at: string;
    products: (SaleLine & { gtin: string | null })[];
    customer: { id: number; name: string; phone: string | null };
    ticket: {
        width: 58 | 80;
        codepage: '1252' | '850' | '858';
        business_name: string;
        legal_name: string;
        rfc: string;
        address: string;
        phone: string;
        footer: string;
        drawer: boolean;
        auto_print: boolean;
        public_url: string;
        logos: Record<string, string>;
    };
}
export interface OfflineSale {
    client_uuid: string;
    user_id: number;
    seller: string;
    public_token: string;
    offline_ref: string;
    offline_at: string;
    cash_session_id: number;
    items: SaleLine[];
    payments: Payment[];
    discount: number;
    notes: string;
    state: 'pendiente' | 'subiendo' | 'con error';
    error?: string;
}
export interface SyncResult {
    client_uuid: string;
    folio?: string;
    id?: number;
    error?: string;
    notice?: string | null;
}
const channel =
    typeof window !== 'undefined' && typeof BroadcastChannel !== 'undefined'
        ? new BroadcastChannel('techcomputer-pos')
        : undefined;
if (channel)
    channel.onmessage = () => window.dispatchEvent(new Event('pos-outbox'));

const alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
export function randomToken(length = 40) {
    return Array.from(
        crypto.getRandomValues(new Uint8Array(length)),
        (n) => alphabet[n % 32],
    ).join('');
}
export function saleUuid() {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, (n) => n.toString(16).padStart(2, '0')).join(
        '',
    );
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
export function offlineRef(date = new Date()) {
    const day = [date.getFullYear() % 100, date.getMonth() + 1, date.getDate()]
        .map((n) => String(n).padStart(2, '0'))
        .join('');
    return `SC-${day}-${randomToken(6)}`;
}
export function localSearch(catalog: Catalog, query: string, exact = false) {
    const text = query.trim().toLocaleLowerCase('es-MX');
    if (!text) return [];
    const compact = (value: string) =>
        value
            .normalize('NFD')
            .replace(/\p{M}/gu, '')
            .toLocaleLowerCase('es-MX')
            .replace(/[\s.-]+/gu, '');
    const words = text.split(/\s+/);
    return catalog.products
        .filter((p) =>
            exact
                ? [p.sku, p.gtin, p.model].some(
                      (code) => !!code && compact(code) === compact(text),
                  )
                : words.every((word) =>
                      `${p.sku ?? ''} ${p.brand ?? ''} ${p.model ?? ''} ${p.description}`
                          .toLocaleLowerCase('es-MX')
                          .includes(word),
                  ),
        )
        .slice(0, 20);
}
export class HttpError extends Error {
    constructor(
        public status: number,
        public body: Record<string, unknown> = {},
    ) {
        super(
            typeof body.message === 'string'
                ? body.message
                : 'No se pudo completar la solicitud.',
        );
    }
}
export function isNetworkError(error: unknown) {
    return (
        error instanceof TypeError ||
        (error instanceof Error &&
            ['AbortError', 'TimeoutError'].includes(error.name))
    );
}
export async function jsonRequest<T>(
    url: string,
    body?: unknown,
    fetcher: typeof fetch = fetch,
): Promise<T> {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 15_000);
    try {
        const token = decodeURIComponent(
            document.cookie
                .split('; ')
                .find((c) => c.startsWith('XSRF-TOKEN='))
                ?.slice(11) ?? '',
        );
        const response = await fetcher(url, {
            method: body === undefined ? 'GET' : 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': token,
            },
            credentials: 'same-origin',
            cache: 'no-store',
            signal: controller.signal,
            ...(body === undefined ? {} : { body: JSON.stringify(body) }),
        });
        if (!response.ok)
            throw new HttpError(
                response.status,
                (await response.json().catch(() => ({}))) as Record<
                    string,
                    unknown
                >,
            );
        return (await response.json()) as T;
    } catch (error) {
        if (isNetworkError(error)) reportNetworkError();
        throw error;
    } finally {
        clearTimeout(timeout);
    }
}
export class OfflineStore {
    private db: Promise<IDBDatabase>;
    constructor(
        public userId: number,
        factory: IDBFactory = indexedDB,
    ) {
        this.db = new Promise((resolve, reject) => {
            const open = factory.open(`techcomputer-pos-${userId}`, 1);
            open.onupgradeneeded = () => {
                open.result.createObjectStore('sales', {
                    keyPath: 'client_uuid',
                });
                open.result.createObjectStore('catalog');
            };
            open.onsuccess = () => resolve(open.result);
            open.onerror = () => reject(open.error);
            open.onblocked = () =>
                reject(
                    new Error(
                        'Cierra otras pestañas del punto de venta e intenta de nuevo.',
                    ),
                );
        });
    }
    private async transaction<T>(
        store: string,
        mode: IDBTransactionMode,
        action: (store: IDBObjectStore) => IDBRequest<T>,
    ): Promise<T> {
        const db = await this.db;
        return new Promise((resolve, reject) => {
            const tx = db.transaction(store, mode);
            const request = action(tx.objectStore(store));
            tx.oncomplete = () => {
                resolve(request.result);
                if (mode === 'readwrite') {
                    window.dispatchEvent(new Event('pos-outbox'));
                    channel?.postMessage(this.userId);
                }
            };
            tx.onerror = () => reject(tx.error ?? request.error);
            tx.onabort = () =>
                reject(
                    tx.error ??
                        new Error(
                            'No se pudo guardar la venta en esta computadora.',
                        ),
                );
        });
    }
    list() {
        return this.transaction('sales', 'readonly', (s) =>
            s.getAll(),
        ) as Promise<OfflineSale[]>;
    }
    async save(sale: OfflineSale) {
        if (sale.user_id !== this.userId)
            throw new Error('La venta pertenece a otro usuario.');
        await this.transaction('sales', 'readwrite', (s) => s.add(sale));
    }
    update(sale: OfflineSale) {
        return this.transaction('sales', 'readwrite', (s) => s.put(sale));
    }
    catalog() {
        return this.transaction('catalog', 'readonly', (s) =>
            s.get('current'),
        ) as Promise<Catalog | undefined>;
    }
    saveCatalog(catalog: Catalog) {
        return this.transaction('catalog', 'readwrite', (s) =>
            s.put(catalog, 'current'),
        );
    }
    async confirm(result: SyncResult) {
        if (result.folio && Number.isInteger(result.id) && !result.error)
            await this.transaction('sales', 'readwrite', (s) =>
                s.delete(result.client_uuid),
            );
    }
}
export async function syncOutbox(
    store: OfflineStore,
    send: (sales: OfflineSale[]) => Promise<{ results: SyncResult[] }>,
) {
    const notices: string[] = [];
    for (const sale of await store.list()) {
        await store.update({ ...sale, state: 'subiendo', error: undefined });
        try {
            const response = await send([sale]);
            const result = response.results.find(
                (r) => r.client_uuid === sale.client_uuid,
            );
            if (
                !result?.folio ||
                !Number.isInteger(result.id) ||
                result.error
            ) {
                await store.update({
                    ...sale,
                    state: 'con error',
                    error:
                        result?.error ??
                        'El servidor no confirmó la venta. Reintenta.',
                });
            } else {
                await store.confirm(result);
                notices.push(
                    `${sale.offline_ref} → ${result.folio}${result.notice ? ` · ${result.notice}` : ''}`,
                );
            }
        } catch (error) {
            await store.update({
                ...sale,
                state: 'pendiente',
                error: undefined,
            });
            throw error;
        }
    }
    return notices;
}
