export const FRESH_FOR = 15 * 60_000;
export interface InquiryItem {
    description: string;
    quantity: number;
    unit_price: string | null;
    total: string | null;
}
export interface InquiryDocument {
    id: number;
    folio: string;
    date: string;
    customer: string | null;
    status: string;
    total: string;
    valid_until?: string | null;
    offline_ref?: string | null;
    seller?: string | null;
    payments?: { method: string; amount: string }[];
    items: InquiryItem[];
}
export interface InquiryData {
    generated_at: string;
    products: {
        id: number;
        sku: string | null;
        brand: string | null;
        model: string | null;
        description: string;
        category: string | null;
        price: string | null;
        stock: number;
        stock_24h: number;
        warranty_months: number | null;
        is_published: boolean;
    }[];
    customers: {
        id: number;
        name: string;
        phone: string | null;
        email: string | null;
        rfc: string | null;
    }[];
    quotes: InquiryDocument[];
    sales: InquiryDocument[];
}
export function normalizeSearch(value: string): string {
    return value
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .toLocaleLowerCase('es-MX');
}
export function searchLocal<T>(rows: T[], query: string): T[] {
    const words = normalizeSearch(query).trim().split(/\s+/);
    return rows.filter((row) => {
        const text = normalizeSearch(JSON.stringify(row));
        return words.every((word) => text.includes(word));
    });
}
export function isFresh(
    data: InquiryData | undefined,
    now = Date.now(),
): boolean {
    const age = now - Date.parse(data?.generated_at ?? '');
    return age >= 0 && age < FRESH_FOR;
}

interface Lease {
    token: string;
    until: number;
}
export class InquiryStore {
    private db: Promise<IDBDatabase>;
    constructor(
        public userId: number,
        factory: IDBFactory = indexedDB,
    ) {
        this.db = new Promise((resolve, reject) => {
            const open = factory.open(`techcomputer-inquiry-${userId}`, 1);
            open.onupgradeneeded = () =>
                open.result.createObjectStore('snapshot');
            open.onsuccess = () => resolve(open.result);
            open.onerror = () => reject(open.error);
            open.onblocked = () =>
                reject(new Error('No se pudo abrir la consulta local.'));
        });
    }
    private async transaction<T>(
        mode: IDBTransactionMode,
        action: (store: IDBObjectStore, done: (value: T) => void) => void,
    ): Promise<T> {
        const db = await this.db;
        return new Promise((resolve, reject) => {
            const tx = db.transaction('snapshot', mode);
            let result: T;
            tx.oncomplete = () => resolve(result);
            tx.onerror = () => reject(tx.error);
            tx.onabort = () =>
                reject(
                    tx.error ??
                        new Error('No se pudo guardar la consulta local.'),
                );
            action(tx.objectStore('snapshot'), (value) => {
                result = value;
            });
        });
    }
    read(): Promise<InquiryData | undefined> {
        return this.transaction('readonly', (store, done) => {
            const request = store.get('current');
            request.onsuccess = () => done(request.result);
        });
    }
    async refresh(
        download: () => Promise<InquiryData>,
        now = Date.now(),
    ): Promise<boolean> {
        const token = crypto.randomUUID();
        // La transacción serializa también pestañas sin Web Locks. Caduca si la pestaña muere.
        const acquired = await this.transaction<boolean>(
            'readwrite',
            (store, done) => {
                const current = store.get('current');
                const lease = store.get('lease');
                lease.onsuccess = () => {
                    if (
                        isFresh(current.result, now) ||
                        ((lease.result as Lease | undefined)?.until ?? 0) > now
                    )
                        return done(false);
                    store.put({ token, until: now + 30_000 }, 'lease');
                    done(true);
                };
            },
        );
        if (!acquired) return false;
        try {
            const data = await download();
            return await this.transaction<boolean>(
                'readwrite',
                (store, done) => {
                    const request = store.get('lease');
                    request.onsuccess = () => {
                        // Cerrar sesión invalida la descarga en curso antes de borrar la copia.
                        if (
                            (request.result as Lease | undefined)?.token !==
                            token
                        )
                            return done(false);
                        store.put(data, 'current');
                        store.delete('lease');
                        done(true);
                    };
                },
            );
        } finally {
            await this.transaction<void>('readwrite', (store, done) => {
                const request = store.get('lease');
                request.onsuccess = () => {
                    if ((request.result as Lease | undefined)?.token === token)
                        store.delete('lease');
                    done();
                };
            });
        }
    }
    clear(): Promise<void> {
        return this.transaction('readwrite', (store, done) => {
            store.clear();
            done();
        });
    }
}

export const INQUIRY_LOGOUT_KEY = 'techcomputer-inquiry-logout';
export async function clearInquiryData(userId: number, factory?: IDBFactory) {
    window.dispatchEvent(new CustomEvent('inquiry-logout', { detail: userId }));
    try {
        localStorage.setItem(
            INQUIRY_LOGOUT_KEY,
            JSON.stringify({ userId, at: crypto.randomUUID() }),
        );
    } catch {
        /* El borrado de IndexedDB sigue disponible. */
    }
    try {
        await new InquiryStore(userId, factory).clear();
    } catch {
        /* Una falla local no impide salir. */
    }
}
