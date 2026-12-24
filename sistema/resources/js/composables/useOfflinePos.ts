import {
    computed,
    inject,
    onBeforeUnmount,
    onMounted,
    provide,
    ref,
    watch,
} from 'vue';
import type { InjectionKey } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { cash, pos } from '@/routes/admin';
import { catalog as catalogRoute, sync } from '@/routes/admin/sales';
import {
    HttpError,
    isNetworkError,
    jsonRequest,
    OfflineStore,
    syncOutbox,
} from '@/pos/offline';
import type { Catalog, OfflineSale } from '@/pos/offline';
import { notify } from '@/portal/notify';
import type { createPortalConnection } from './usePortalConnection';

const posKey: InjectionKey<ReturnType<typeof provideOfflinePos>> =
    Symbol('offline sales');

export function provideOfflinePos(
    connection: ReturnType<typeof createPortalConnection>,
) {
    const page = usePage();
    const user = page.props.auth.user;
    const { offline } = connection;
    const store = window.indexedDB ? new OfflineStore(user.id) : undefined;
    const catalog = ref<Catalog>();
    const sales = ref<OfflineSale[]>([]);
    const uploadCount = ref(0);
    const loginRequired = ref(false);
    const storageReady = ref(false);
    let lastErrors = '';
    let disposed = false;

    const refresh = async () => {
        if (!store) return;
        try {
            sales.value = await store.list();
        } catch {
            storageReady.value = false;
        }
    };
    async function download() {
        if (offline.value || !store) return;
        try {
            const snapshot = await jsonRequest<Catalog>(catalogRoute.url());
            await store.saveCatalog(snapshot);
            catalog.value = snapshot;
        } catch {
            /* La instantánea anterior sigue disponible. */
        }
    }
    async function upload() {
        if (
            disposed ||
            uploadCount.value ||
            offline.value ||
            !storageReady.value ||
            !store ||
            !sales.value.length
        )
            return;
        uploadCount.value = sales.value.length;
        try {
            const run = async () => {
                if (disposed || offline.value) return;
                const notices = await syncOutbox(store, (rows) =>
                    jsonRequest(sync.url(), { sales: rows }),
                );
                if (notices.length) {
                    notify.success(
                        notices.length === 1
                            ? '1 venta subida'
                            : `${notices.length} ventas subidas`,
                        {
                            description: notices.join('\n'),
                            sound: 'uploaded',
                        },
                    );
                }
                loginRequired.value = false;
            };
            if (navigator.locks)
                await navigator.locks.request(`pos-sync-${user.id}`, run);
            else await run();
        } catch (error) {
            if (error instanceof HttpError && [401, 419].includes(error.status))
                loginRequired.value = true;
            else if (!isNetworkError(error))
                notify.error('No se pudieron subir las ventas.', {
                    description: 'Se conservan en esta computadora.',
                    id: 'pos-upload-error',
                });
        } finally {
            await refresh();
            uploadCount.value = 0;
            const errors = sales.value
                .filter((sale) => sale.error)
                .map((sale) => `${sale.offline_ref}: ${sale.error}`)
                .join('\n');
            if (errors && errors !== lastErrors)
                notify.warning('Hay ventas pendientes con error.', {
                    description: errors,
                    id: 'pos-outbox-errors',
                });
            lastErrors = errors;
        }
    }
    connection.register({
        label: 'Ventas',
        count: () => sales.value.length,
        uploading: () => uploadCount.value,
        upload,
        issue: () =>
            loginRequired.value
                ? 'Inicia sesión para subir las ventas pendientes.'
                : !storageReady.value
                  ? 'Bandeja local no disponible.'
                  : '',
        errors: () =>
            sales.value.flatMap((sale) =>
                sale.error
                    ? [
                          {
                              id: sale.client_uuid,
                              label: sale.offline_ref,
                              text: sale.error,
                          },
                      ]
                    : [],
            ),
    });

    const onSalesPage = computed(() =>
        [pos.url(), cash.url()].includes(page.url.split('?')[0]),
    );
    watch(onSalesPage, (active) => {
        if (active) void download();
    });
    watch(offline, (down) => {
        if (!down && onSalesPage.value) void download();
    });
    const changed = () => void refresh();
    let snapshot: ReturnType<typeof setInterval>;
    onMounted(async () => {
        window.addEventListener('pos-outbox', changed);
        snapshot = setInterval(() => {
            if (onSalesPage.value) void download();
        }, 15 * 60_000);
        try {
            if (!store) throw new Error();
            catalog.value = await store.catalog();
            sales.value = await store.list();
            storageReady.value = true;
        } catch {
            if (onSalesPage.value)
                notify.error('No se pudo abrir la bandeja local.', {
                    description:
                        'Habilita el almacenamiento del navegador y conserva el carrito.',
                });
            return;
        }
        if (disposed) return;
        if (onSalesPage.value) void download();
        if (sales.value.length) await upload();
    });

    onBeforeUnmount(() => {
        disposed = true;
        clearInterval(snapshot);
        window.removeEventListener('pos-outbox', changed);
    });

    const state = {
        user,
        store,
        catalog,
        sales,
        offline,
        storageReady,
        refresh,
    };
    provide(posKey, state);
    return state;
}

export function useOfflinePos() {
    return inject(posKey)!;
}
