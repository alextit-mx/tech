import { onBeforeUnmount, onMounted, shallowRef } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { inquiry, pos } from '@/routes/admin';
import { data as inquiryData } from '@/routes/admin/inquiry';
import { catalog as catalogRoute } from '@/routes/admin/sales';
import { InquiryStore, FRESH_FOR, INQUIRY_LOGOUT_KEY } from '@/inquiry/offline';
import type { InquiryData } from '@/inquiry/offline';
import { jsonRequest, OfflineStore } from '@/pos/offline';
import type { Catalog } from '@/pos/offline';
import { registerPosWorker } from '@/pos/serviceWorker';
import type { PosWorkerStatus } from '@/pos/serviceWorker';
import { watch } from 'vue';
import type { createPortalConnection } from './usePortalConnection';

export const portalPreparation = shallowRef<PosWorkerStatus>({
    state: 'preparando',
});
export function useOfflinePortal({
    offline,
}: ReturnType<typeof createPortalConnection>) {
    const page = usePage();
    const userId = page.props.auth.user.id;
    let store: InquiryStore | undefined;
    let stopped = false;
    let timer: ReturnType<typeof setInterval>;
    let stopBefore: (() => void) | undefined;
    let stopNetwork: (() => void) | undefined;
    let stopFinish: (() => void) | undefined;
    let stopNavigate: (() => void) | undefined;
    let preparing: Promise<PosWorkerStatus> | undefined;
    let prepareAgain = false;
    let destination: URL | undefined;
    const changed = () => window.dispatchEvent(new Event('inquiry-updated'));
    const stop = (event: Event) => {
        if ((event as CustomEvent<number>).detail === userId) {
            stopped = true;
            changed();
        }
    };
    const storage = (event: StorageEvent) => {
        if (event.key !== INQUIRY_LOGOUT_KEY || !event.newValue) return;
        try {
            if (JSON.parse(event.newValue).userId === userId) {
                stopped = true;
                window.dispatchEvent(
                    new CustomEvent('inquiry-logout', { detail: userId }),
                );
            }
        } catch {
            /* Ignora valores ajenos a este portal. */
        }
    };
    async function refresh() {
        if (stopped || offline.value || !store) return;
        try {
            const saved = await store.refresh(() =>
                jsonRequest<InquiryData>(inquiryData.url()),
            );
            if (!stopped) {
                changed();
                if (saved) {
                    try {
                        localStorage.setItem(
                            'techcomputer-inquiry-updated',
                            crypto.randomUUID(),
                        );
                    } catch {
                        /* La copia local ya está guardada. */
                    }
                }
            }
        } catch {
            /* Conserva la última copia disponible sin bloquear el portal. */
        }
    }
    function prepare() {
        if (stopped || offline.value) return;
        if (preparing) {
            prepareAgain = true;
            return;
        }
        preparing = registerPosWorker(
            async () => {
                const catalogStore = new OfflineStore(userId);
                let catalog = await catalogStore.catalog();
                if (
                    !catalog ||
                    Date.now() - Date.parse(catalog.generated_at) >= FRESH_FOR
                ) {
                    catalog = await jsonRequest<Catalog>(catalogRoute.url());
                    if (!stopped) await catalogStore.saveCatalog(catalog);
                }
                return catalog;
            },
            (status) => {
                if (!offline.value || status.state === 'listo')
                    portalPreparation.value = status;
            },
            page.props.auth.canSell,
        ).finally(() => {
            preparing = undefined;
            if (prepareAgain && !stopped) {
                prepareAgain = false;
                prepare();
            }
        });
    }
    async function readSavedCopy() {
        try {
            const saved = await (
                await caches.open('pos-pages-v1')
            ).match(page.props.auth.canSell ? pos.url() : inquiry.url());
            const savedAt = saved?.headers.get('X-POS-Saved-At');
            if (offline.value)
                portalPreparation.value =
                    savedAt && Number.isFinite(Date.parse(savedAt))
                        ? { state: 'listo', savedAt }
                        : {
                              state: 'no disponible',
                              reason: 'no hay una copia guardada',
                          };
        } catch {
            if (offline.value)
                portalPreparation.value = {
                    state: 'no disponible',
                    reason: 'almacenamiento bloqueado',
                };
        }
    }
    watch(offline, (down) => {
        if (down) void readSavedCopy();
        else {
            void refresh();
            prepare();
        }
    });
    onMounted(() => {
        try {
            store = new InquiryStore(userId);
            void refresh();
        } catch {
            /* El portal funciona aunque el navegador bloquee IndexedDB. */
        }
        window.addEventListener('storage', storage);
        window.addEventListener('inquiry-logout', stop);
        timer = setInterval(() => void refresh(), FRESH_FOR);
        stopNavigate = router.on('navigate', () => {
            void refresh();
            if (page.url.split('?')[0] === pos.url()) prepare();
        });
        stopBefore = router.on('before', (event) => {
            if (event.detail.visit.prefetch || event.detail.visit.async) return;
            destination =
                event.detail.visit.method === 'get'
                    ? event.detail.visit.url
                    : undefined;
        });
        stopFinish = router.on('finish', (event) => {
            if (
                !event.detail.visit.prefetch &&
                event.detail.visit.url.href === destination?.href
            )
                destination = undefined;
        });
        stopNetwork = router.on('networkError', (event) => {
            const error = event.detail.error;
            if ('url' in error && error.url && error.url !== destination?.href)
                return;
            if (
                !destination ||
                destination.origin !== location.origin ||
                !(
                    destination.pathname === '/admin' ||
                    destination.pathname.startsWith('/admin/')
                )
            )
                return;
            event.preventDefault();
            if (
                !window.dispatchEvent(
                    new Event('portal-offline-navigation', {
                        cancelable: true,
                    }),
                )
            )
                return;
            window.location.assign(
                destination.pathname === pos.url() ? pos.url() : inquiry.url(),
            );
        });
        if (offline.value) void readSavedCopy();
        else prepare();
    });
    onBeforeUnmount(() => {
        stopped = true;
        clearInterval(timer);
        window.removeEventListener('storage', storage);
        window.removeEventListener('inquiry-logout', stop);
        stopBefore?.();
        stopNetwork?.();
        stopFinish?.();
        stopNavigate?.();
    });
}
