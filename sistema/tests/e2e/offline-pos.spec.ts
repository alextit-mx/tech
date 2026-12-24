import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import type { Catalog } from '../../resources/js/pos/offline';

async function login(page: Page) {
    await page.goto('/login');
    await page
        .getByLabel('Correo electrónico', { exact: true })
        .fill('r43@example.test');
    await page.getByLabel('Contraseña', { exact: true }).fill('password');
    await page
        .getByRole('button', { name: 'Iniciar sesión', exact: true })
        .click();
    await page.waitForURL('**/admin');
}
// R56: el estado de conexión, la copia sin internet y la impresora viven en el panel
// del indicador de la barra superior (antes era una franja en el punto de venta).
async function expectConnectionPanel(page: Page, text: string | RegExp) {
    const panel = page.locator('.portal-connection-panel');
    if (!(await panel.isVisible())) {
        await page.locator('.portal-connection-trigger').click();
    }
    await expect(panel).toContainText(text);
    await page.keyboard.press('Escape');
    await expect(panel).toBeHidden();
}
async function openPos(page: Page) {
    await login(page);
    const snapshot = page.waitForResponse('**/admin/punto-de-venta/catalogo');
    await page.goto('/admin/punto-de-venta');
    const response = await snapshot;
    expect(response.ok()).toBe(true);
    await expect
        .poll(async () =>
            page.evaluate(async () => {
                const dbs = await indexedDB.databases();
                return dbs.some((db) =>
                    db.name?.startsWith('techcomputer-pos-'),
                );
            }),
        )
        .toBe(true);
    await expectConnectionPanel(page, 'Impresora lista:');
    const data = (await response.json()) as Catalog;
    return data.products.find((p) => p.sku === 'R43-TEST')!.stock!;
}
async function waitForOfflineCopy(page: Page) {
    await expectConnectionPanel(
        page,
        /Lista · copia del \d{2}\/\d{2}\/\d{4} a las \d{2}:\d{2}/,
    );
    await page.waitForFunction(() => !!navigator.serviceWorker.controller);
    await expect
        .poll(() =>
            page.evaluate(async () => {
                const cache = await caches.open('pos-pages-v1');
                return !!(await cache.match('/admin/punto-de-venta'));
            }),
        )
        .toBe(true);
}

async function addItem(page: Page) {
    await page.locator('#pos-search').fill('R43-TEST');
    await page.locator('#pos-search').press('Enter');
    await expect(
        page.locator('input[aria-label="Recibido del pago 1"]'),
    ).toBeVisible();
    await page.locator('#pos-received-0').fill('200');
    await expect(page.locator('#pos-charge')).toHaveText('Cobrar $116.00');
}

for (const lostResponse of [false, true]) {
    test(
        lostResponse
            ? 'respuesta perdida: el cobro en línea y el provisional son una sola venta'
            : 'recarga sin red, vende con la instantánea e imprime; sincroniza una sola vez',
        async ({ page, context }) => {
            const printed: string[] = [];
            await context.route('http://127.0.0.1:17891/**', async (route) => {
                const request = route.request();
                if (request.method() === 'OPTIONS') {
                    await route.fulfill({
                        status: 204,
                        headers: {
                            'Access-Control-Allow-Origin':
                                'http://127.0.0.1:8137',
                            'Access-Control-Allow-Methods':
                                'GET, POST, OPTIONS',
                            'Access-Control-Allow-Headers': 'Content-Type',
                            'Access-Control-Allow-Private-Network': 'true',
                        },
                    });
                    return;
                }
                if (request.url().endsWith('/print'))
                    printed.push(
                        (request.postDataJSON() as { data: string }).data,
                    );
                await route.fulfill({
                    json: request.url().endsWith('/status')
                        ? {
                              agent: 'TechComputerImpresion',
                              version: '1.0.1',
                              printer: 'Simulada',
                              width: 58,
                              ready: true,
                          }
                        : { ok: true },
                    headers: { 'Access-Control-Allow-Origin': '*' },
                });
            });
            const stockBefore = await openPos(page);
            if (!lostResponse) {
                await waitForOfflineCopy(page);
                // Windows puede conservar onLine=true aunque no haya salida a internet.
                await page.addInitScript(() => {
                    Object.defineProperty(navigator, 'onLine', {
                        get: () => true,
                    });
                });
                await context.setOffline(true);
                await page.reload();
                await expectConnectionPanel(
                    page,
                    'Abierto sin internet con la información guardada',
                );
                await expectConnectionPanel(page, 'Impresora lista:');
            }
            await addItem(page);
            if (lostResponse) {
                await page.route(
                    '**/admin/ventas',
                    async (route) => {
                        if (route.request().method() !== 'POST') {
                            await route.continue();
                            return;
                        }
                        await route.fetch();
                        await route.abort('internetdisconnected');
                    },
                    { times: 1 },
                );
            }
            // Se registra antes de cobrar: con "respuesta perdida" hay internet y, desde R56,
            // la venta provisional se sube en cuanto el portal confirma la conexión.
            const uploaded: string[] = [];
            await page.route('**/admin/ventas/sincronizar', async (route) => {
                const data = route.request().postDataJSON() as {
                    sales: { client_uuid: string }[];
                };
                uploaded.push(data.sales[0].client_uuid);
                await route.continue();
            });
            // R56: la confirmación y el aviso son alertas del portal, no diálogos nativos.
            await page.locator('#pos-charge').click();
            const confirmation = page.getByRole('dialog', {
                name: 'Guardar venta sin internet',
            });
            await expect(confirmation).toContainText(
                'Guarda la venta en esta computadora e imprime un ticket provisional.',
            );
            await confirmation
                .getByRole('button', { name: 'Guardar venta', exact: true })
                .click();
            const saved = page.getByRole('dialog', {
                name: 'Venta guardada sin internet',
            });
            await expect(saved).toContainText('Folio provisional SC-');
            const provisional = (await saved.innerText()).match(
                /SC-\d{6}-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{6}/,
            )?.[0];
            expect(provisional).toBeTruthy();
            await expect(
                page.getByText('Ticket provisional impreso', { exact: true }),
            ).toBeVisible();
            await saved
                .getByRole('button', { name: 'Cerrar', exact: true })
                .click();
            await expect(saved).toBeHidden();
            if (!lostResponse) {
                // Sin internet real la venta sigue pendiente: no se puede salir.
                await page
                    .getByRole('button', { name: /^Administración/ })
                    .click();
                await page
                    .getByRole('link', {
                        name: 'Consulta sin internet',
                        exact: true,
                    })
                    .click();
                await expect(
                    page.getByText(
                        'Sube las ventas pendientes antes de salir del punto de venta.',
                        { exact: true },
                    ),
                ).toBeVisible();
                await expect(page).toHaveURL(/\/admin\/punto-de-venta$/);
            }
            expect(printed).toHaveLength(1);
            const bytes = Buffer.from(printed[0], 'base64').toString('latin1');
            expect(bytes).toContain('Folio provisional');
            expect(bytes.endsWith('\x1dVB\x00\x1bp\x00\x19\xfa')).toBe(true);
            await context.setOffline(false);
            await page.evaluate(() =>
                window.dispatchEvent(new Event('online')),
            );
            if (!lostResponse) {
                await expect(
                    page.getByText(`${provisional} → VTA-`, { exact: false }),
                ).toBeVisible();
            }
            await expect.poll(() => uploaded.length).toBeGreaterThan(0);
            expect(new Set(uploaded).size).toBe(1);
            await page.evaluate(() =>
                window.dispatchEvent(new Event('online')),
            );
            await page.goto(`/admin/ventas?search=${provisional}`);
            await expect(page.locator('tbody tr')).toHaveCount(1);
            await expect(
                page.getByText(`Registrada sin conexión · ${provisional}`, {
                    exact: true,
                }),
            ).toBeVisible();
            const response = await page.request.get(
                '/admin/punto-de-venta/catalogo',
            );
            const data = (await response.json()) as Catalog;
            expect(data.products.find((p) => p.sku === 'R43-TEST')?.stock).toBe(
                stockBefore - 1,
            );
            expect(uploaded).toHaveLength(1);
            expect(printed).toHaveLength(1);
        },
    );
}

test('sin copia muestra la página mínima y no almacena otras páginas ni JSON', async ({
    page,
    context,
}) => {
    await context.route('http://127.0.0.1:17891/**', (route) =>
        route.fulfill({
            json: {
                agent: 'TechComputerImpresion',
                version: '1.0.1',
                printer: 'Simulada',
                width: 58,
                ready: true,
            },
            headers: { 'Access-Control-Allow-Origin': '*' },
        }),
    );
    const worker = await page.request.get('/pos-sw.js');
    expect(worker.ok()).toBe(true);
    expect(worker.headers()['content-type']).toMatch(/javascript/);
    await openPos(page);
    await waitForOfflineCopy(page);
    await page.evaluate(async () => {
        const registration = await navigator.serviceWorker.getRegistration();
        const channel = new MessageChannel();
        await new Promise<void>((resolve) => {
            channel.port1.onmessage = () => {
                channel.port1.close();
                resolve();
            };
            registration!.active!.postMessage({ type: 'POS_LOGOUT' }, [
                channel.port2,
            ]);
        });
        await caches.delete('pos-pages-v1');
    });
    await context.setOffline(true);
    await page.goto('/admin/punto-de-venta?offline=1');
    await expect(
        page.getByText(
            'Abre el punto de venta una vez con internet para poder usarlo sin conexión',
            { exact: true },
        ),
    ).toBeVisible();
    await expect(page.locator('#pos-search')).toHaveCount(0);
    const keys = await page.evaluate(async () => {
        const result: string[] = [];
        for (const name of await caches.keys()) {
            for (const request of await (await caches.open(name)).keys())
                result.push(new URL(request.url).pathname);
        }
        return result;
    });
    expect(keys.every((path) => path.startsWith('/build/assets/'))).toBe(true);
});

test('cerrar sesión borra las cachés del punto de venta y conserva IndexedDB', async ({
    page,
    context,
}) => {
    await context.route('http://127.0.0.1:17891/**', (route) =>
        route.fulfill({
            json: {
                agent: 'TechComputerImpresion',
                version: '1.0.1',
                printer: 'Simulada',
                width: 58,
                ready: true,
            },
            headers: { 'Access-Control-Allow-Origin': '*' },
        }),
    );
    await openPos(page);
    await waitForOfflineCopy(page);
    await expect
        .poll(() =>
            page.evaluate(async () => {
                const databases = await indexedDB.databases();
                return databases.some((db) =>
                    db.name?.startsWith('techcomputer-inquiry-'),
                );
            }),
        )
        .toBe(true);
    const databases = await page.evaluate(async () =>
        (await indexedDB.databases()).map((db) => db.name),
    );
    await page.evaluate(async () => {
        await caches.open('pos-pages-v0');
        await caches.open('pos-assets-v0');
        await caches.open('unrelated-cache');
    });
    await page.getByRole('button', { name: /R43/ }).click();
    await page.locator('[data-test="logout-button"]').click();
    await page.waitForURL('http://127.0.0.1:8137/');
    expect(await page.evaluate(() => caches.keys())).toEqual([
        'unrelated-cache',
    ]);
    expect(
        await page.evaluate(async () =>
            (await indexedDB.databases()).map((db) => db.name),
        ),
    ).toEqual(databases);
    expect(
        await page.evaluate(async () => {
            const databases = await indexedDB.databases();
            const name = databases.find((db) =>
                db.name?.startsWith('techcomputer-inquiry-'),
            )!.name!;
            return new Promise((resolve, reject) => {
                const open = indexedDB.open(name);
                open.onerror = () => reject(open.error);
                open.onsuccess = () => {
                    const request = open.result
                        .transaction('snapshot')
                        .objectStore('snapshot')
                        .get('current');
                    request.onsuccess = () => {
                        open.result.close();
                        resolve(request.result ?? null);
                    };
                };
            });
        }),
    ).toBeNull();
    await context.setOffline(true);
    await page.goto('/admin/punto-de-venta');
    await expect(
        page.getByText(
            'Abre el punto de venta una vez con internet para poder usarlo sin conexión',
            { exact: true },
        ),
    ).toBeVisible();
});

test('abrir el portal prepara consulta y POS; Inertia y navegación completa recuperan la consulta sin red', async ({
    page,
    context,
}) => {
    await page.goto('/login');
    await page.evaluate(async () => {
        await navigator.serviceWorker.register('/pos-sw.js', {
            scope: '/admin/punto-de-venta',
            type: 'module',
        });
        await navigator.serviceWorker.register('/pos-sw.js', {
            scope: '/admin/',
            type: 'module',
        });
    });
    await login(page);
    await expect(
        page.getByText('Panel de control', { exact: true }),
    ).toBeVisible();
    await expect
        .poll(() =>
            page.evaluate(async () => {
                const cache = await caches.open('pos-pages-v1');
                return (
                    !!(await cache.match('/admin/consulta')) &&
                    !!(await cache.match('/admin/punto-de-venta'))
                );
            }),
        )
        .toBe(true);
    await expect
        .poll(() =>
            page.evaluate(async () => {
                const registrations =
                    await navigator.serviceWorker.getRegistrations();
                return registrations.map((r) => new URL(r.scope).pathname);
            }),
        )
        .toEqual(['/admin']);
    await expect
        .poll(() =>
            page.evaluate(async () => {
                const dbs = await indexedDB.databases();
                const name = dbs.find((db) =>
                    db.name?.startsWith('techcomputer-inquiry-'),
                )?.name;
                if (!name) return false;
                return new Promise<boolean>((resolve, reject) => {
                    const open = indexedDB.open(name);
                    open.onerror = () => reject(open.error);
                    open.onsuccess = () => {
                        const request = open.result
                            .transaction('snapshot')
                            .objectStore('snapshot')
                            .get('current');
                        request.onsuccess = () => {
                            open.result.close();
                            resolve(!!request.result?.products.length);
                        };
                    };
                });
            }),
        )
        .toBe(true);
    await context.setOffline(true);
    await page.getByRole('button', { name: /^Catálogo/ }).click();
    await page.getByRole('link', { name: 'Productos', exact: true }).click();
    await page.waitForURL('**/admin/consulta');
    await expect(
        page.getByRole('heading', { name: 'Consulta sin internet' }),
    ).toBeVisible();
    await expect(
        page.getByText('Sin internet: solo consulta', { exact: true }),
    ).toBeVisible();
    await expect(
        page.getByText('Datos guardados el', { exact: false }),
    ).toBeVisible();
    const search = page.getByRole('searchbox', {
        name: 'Buscar en los datos guardados',
    });
    await search.fill('CONEXION');
    await expect(page.locator('tbody')).toContainText('Memoria sin conexión');
    await page.getByRole('tab', { name: /^Clientes/ }).click();
    await search.fill('jose alvarez');
    await expect(page.locator('tbody')).toContainText('José Álvarez');
    await search.fill('');
    await page.getByRole('tab', { name: /^Cotizaciones/ }).click();
    await page
        .getByRole('button', { name: 'COT-R44-TEST', exact: true })
        .click();
    await expect(page.getByRole('dialog')).toContainText('Partida de consulta');
    await page.getByRole('button', { name: 'Cerrar', exact: true }).click();
    await page.getByRole('tab', { name: /^Ventas/ }).click();
    await page
        .getByRole('button', { name: 'VTA-R44-TEST', exact: true })
        .click();
    await expect(page.getByRole('dialog')).toContainText('Partida de consulta');
    await page.getByRole('button', { name: 'Cerrar', exact: true }).click();
    const portalResponse = await page.goto('/admin');
    expect(portalResponse?.url()).toBe('http://127.0.0.1:8137/admin');
    await expect(
        page.getByRole('heading', { name: 'Consulta sin internet' }),
    ).toBeVisible();
    await page.goto('/admin/products');
    await expect(
        page.getByRole('heading', { name: 'Consulta sin internet' }),
    ).toBeVisible();
    await page.goto('/admin/punto-de-venta');
    await expect(page.locator('#pos-search')).toBeVisible();
    await page.reload();
    await expectConnectionPanel(
        page,
        'Abierto sin internet con la información guardada',
    );
    await page.locator('#pos-search').fill('R43-TEST');
    await page.locator('#pos-search').press('Enter');
    await expect(
        page.locator('input[aria-label="Recibido del pago 1"]'),
    ).toBeVisible();
    await page.goto('/admin/consulta');
    await page.screenshot({
        path: '/tmp/techcomputer-r44-consulta.png',
        fullPage: true,
    });
    await page.evaluate(async () => {
        const name = (await indexedDB.databases()).find((db) =>
            db.name?.startsWith('techcomputer-inquiry-'),
        )!.name!;
        await new Promise<void>((resolve, reject) => {
            const open = indexedDB.open(name);
            open.onerror = () => reject(open.error);
            open.onsuccess = () => {
                const transaction = open.result.transaction(
                    'snapshot',
                    'readwrite',
                );
                transaction.objectStore('snapshot').clear();
                transaction.oncomplete = () => {
                    open.result.close();
                    resolve();
                };
                transaction.onerror = () => reject(transaction.error);
            };
        });
    });
    await page.reload();
    await expect(
        page.getByText(
            'Abre el portal una vez con internet en esta computadora para poder consultar sin conexión',
            { exact: true },
        ),
    ).toBeVisible();
});
