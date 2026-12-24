import { expect, test } from '@playwright/test';
import type { Locator, Page, Request } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import { resolve } from 'node:path';

const sizes = [
    { width: 1440, height: 900 },
    { width: 1024, height: 768 },
    { width: 820, height: 1180 },
];
const image = resolve('public/img/pc-gamer-hero-768.webp');
const captureDir = process.env.R55_ARTIFACTS;

async function login(page: Page, viewport: string) {
    await page.goto('/login');
    await page
        .getByLabel('Correo electrónico', { exact: true })
        .fill(`r55-${viewport}@example.test`);
    await page.getByLabel('Contraseña', { exact: true }).fill('password');
    await page
        .getByRole('button', { name: 'Iniciar sesión', exact: true })
        .click();
    await page.waitForURL('**/admin');
}

async function capture(page: Page, name: string) {
    if (!captureDir) return;
    const { width, height } = page.viewportSize()!;
    const folder = resolve(captureDir, 'capturas', `${width}x${height}`);
    await mkdir(folder, { recursive: true });
    const initial = await page.evaluate(() =>
        document.documentElement.classList.contains('dark'),
    );
    for (const theme of ['claro', 'oscuro']) {
        await page.evaluate(
            (dark) => document.documentElement.classList.toggle('dark', dark),
            theme === 'oscuro',
        );
        await page.screenshot({
            path: resolve(folder, `${name}-${theme}.png`),
            animations: 'disabled',
        });
    }
    await page.evaluate(
        (dark) => document.documentElement.classList.toggle('dark', dark),
        initial,
    );
}

async function enter(page: Page, path: string) {
    await page.goto(path);
    let loads = 0;
    function documentRequest(request: Request) {
        if (
            request.isNavigationRequest() &&
            request.frame() === page.mainFrame()
        )
            loads += 1;
    }
    page.on('request', documentRequest);
    return async () => {
        page.off('request', documentRequest);
        expect(loads, 'no hubo una navegación de documento').toBe(0);
        expect(new URL(page.url()).pathname).toBe(path);
    };
}

const action = (page: Page | Locator, name: string) =>
    page.getByRole('button', { name, exact: true });
const dialog = (page: Page) => page.getByRole('dialog').last();
const row = (page: Page, text: string) =>
    page.locator('tbody tr:visible').filter({ hasText: text });

async function save(page: Page, label: string) {
    await action(dialog(page), label).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
}

for (const viewport of sizes) {
    const label = `${viewport.width}x${viewport.height}`;
    test.describe(label, () => {
        test.use({
            viewport,
            hasTouch: viewport.width < 1280,
            actionTimeout: 10_000,
        });

        test('catálogo y administración conservan la lista y animan el borrado', async ({
            page,
        }) => {
            test.setTimeout(120_000);
            await login(page, label);
            const brand = `Marca R55 ${label}`;
            const checkBrands = await enter(page, '/admin/brands');
            await capture(page, 'marca-1-lista');
            const add = action(page, 'Nueva marca');
            await add.click();
            await expect(page).toHaveURL(/\?nuevo=1$/);
            await expect(
                dialog(page).getByLabel('Nombre de marca'),
            ).toBeVisible();
            await capture(page, 'marca-2-alta');
            const failed = page.waitForResponse(
                (res) =>
                    res.url().endsWith('/admin/brands') && res.status() === 422,
            );
            await action(dialog(page), 'Guardar marca').click();
            await failed;
            const name = dialog(page).getByLabel('Nombre de marca');
            await expect(name).toHaveAttribute('aria-invalid', 'true');
            await expect(name).toBeFocused();
            await capture(page, 'marca-validacion');
            const partial = page.waitForResponse(
                (res) =>
                    res.request().headers()['x-inertia-partial-data'] ===
                    'brands',
            );
            await name.fill(brand);
            await name.press('Control+Enter');
            await partial;
            await expect(row(page, brand)).toBeVisible();
            await expect(row(page, brand)).toHaveClass(/portal-record-updated/);
            await expect(add).toBeFocused();
            await expect(row(page, brand)).toHaveCSS('opacity', '1');
            await capture(page, 'marca-3-guardada');
            await action(row(page, brand), 'Editar').click();
            await dialog(page)
                .getByLabel('Nombre de marca')
                .fill(brand + ' editada');
            await expect(page).toHaveURL(/[?&]editar=\d+/);
            await page.goBack();
            await expect(dialog(page)).toHaveAccessibleName(
                '¿Descartar los cambios?',
            );
            await capture(page, 'descartar-cambios');
            await action(dialog(page), 'Cancelar').click();
            await expect(
                dialog(page).getByLabel('Nombre de marca'),
            ).toHaveValue(brand + ' editada');
            await capture(page, 'marca-edicion');
            await save(page, 'Guardar marca');
            await expect(row(page, brand + ' editada')).toBeVisible();
            await action(row(page, brand), 'Ver').click();
            await expect(dialog(page)).toHaveAccessibleName('Detalle de marca');
            await capture(page, 'marca-detalle');
            await page.goBack();
            await expect(page.getByRole('dialog')).toHaveCount(0);
            await add.click();
            await expect(dialog(page)).toHaveAccessibleName('Nueva marca');
            await page.mouse.click(18, 86);
            await expect(page.getByRole('dialog')).toHaveCount(0);
            await add.click();
            for (let i = 0; i < 6; i++) {
                await page.keyboard.press('Tab');
                await expect(dialog(page).locator(':focus')).toHaveCount(1);
            }
            await dialog(page)
                .getByLabel('Nombre de marca')
                .fill('Debe descartarse');
            await page.keyboard.press('Escape');
            await action(dialog(page), 'Descartar cambios').click();
            await expect(page.getByRole('dialog')).toHaveCount(0);
            await expect(row(page, 'Debe descartarse')).toHaveCount(0);
            await checkBrands();
            await page.goto('/admin/brands?nuevo=1');
            await expect(dialog(page)).toHaveAccessibleName('Nueva marca');
            await page.reload();
            await expect(dialog(page)).toHaveAccessibleName('Nueva marca');
            await page.keyboard.press('Escape');
            await expect(page).toHaveURL(/\/admin\/brands$/);

            const category = `Categoría R55 ${label}`;
            const checkCategories = await enter(page, '/admin/categories');
            await action(page, 'Nueva categoría').click();
            await dialog(page)
                .getByLabel('Nombre de la categoría')
                .fill(category);
            await capture(page, 'categoria-alta');
            await save(page, 'Guardar categoría');
            await expect(row(page, category)).toBeVisible();
            await action(row(page, category), 'Editar').click();
            await dialog(page)
                .getByLabel('Descripción', { exact: true })
                .fill('Catálogo de accesorios');
            await capture(page, 'categoria-edicion');
            await save(page, 'Guardar categoría');
            await expect(row(page, category)).toHaveClass(
                /portal-record-updated/,
            );
            await action(row(page, category), 'Ver').click();
            await expect(dialog(page)).toContainText('Catálogo de accesorios');
            await capture(page, 'categoria-detalle');
            await page.keyboard.press('Escape');
            await checkCategories();

            const user = `Usuario R55 ${label}`;
            const checkUsers = await enter(page, '/admin/users');
            await action(page, 'Nuevo usuario').click();
            await dialog(page).getByLabel('Nombre', { exact: true }).fill(user);
            await dialog(page)
                .getByLabel('Correo', { exact: true })
                .fill(`usuario-r55-${label}@example.test`);
            await dialog(page)
                .getByLabel('Contraseña inicial')
                .fill('clave de prueba');
            await capture(page, 'usuario-alta');
            await save(page, 'Guardar usuario');
            await expect(row(page, user)).toBeVisible();
            await action(row(page, user), 'Editar').click();
            await dialog(page)
                .getByLabel('Nombre', { exact: true })
                .fill(user + ' editado');
            await capture(page, 'usuario-edicion');
            await save(page, 'Guardar usuario');
            await expect(row(page, user + ' editado')).toBeVisible();
            await action(row(page, user), 'Ver').click();
            await capture(page, 'usuario-detalle');
            await page.keyboard.press('Escape');
            await page.route(
                /\/admin\/users\/\d+$/,
                (route) =>
                    route.fulfill({
                        status: 422,
                        json: { message: 'No se pudo cambiar el estado.' },
                    }),
                { times: 1 },
            );
            await action(row(page, user), 'Desactivar').click();
            await expect(
                page.getByText('No se pudo cambiar el estado.'),
            ).toBeVisible();
            await expect(action(row(page, user), 'Desactivar')).toBeEnabled();
            await action(row(page, user), 'Desactivar').click();
            await expect(action(row(page, user), 'Activar')).toBeEnabled();
            await checkUsers();

            const banner = `Banner R55 ${label}`;
            const checkBanners = await enter(page, '/admin/banners');
            await action(page, 'Nuevo banner').click();
            await dialog(page)
                .getByLabel('Imagen de escritorio')
                .setInputFiles(image);
            await dialog(page)
                .getByLabel('Descripción (para lectores de pantalla)')
                .fill(banner);
            await capture(page, 'banner-alta');
            await save(page, 'Guardar banner');
            await expect(row(page, banner)).toBeVisible();
            await action(row(page, banner), 'Editar').click();
            await dialog(page)
                .getByLabel('Descripción (para lectores de pantalla)')
                .fill(banner + ' editado');
            await capture(page, 'banner-edicion');
            await save(page, 'Guardar banner');
            await expect(row(page, banner + ' editado')).toBeVisible();
            await action(row(page, banner), 'Ver').click();
            await expect(dialog(page).getByRole('img')).toBeVisible();
            await capture(page, 'banner-detalle');
            await page.keyboard.press('Escape');
            await capture(page, 'banner-1-antes-de-borrar');
            await action(row(page, banner), 'Eliminar banner').click();
            await expect(dialog(page)).toHaveAccessibleName(
                '¿Eliminar este banner?',
            );
            await expect(page).toHaveURL(/[?&]borrar=\d+/);
            await capture(page, 'banner-2-confirmar-borrado');
            const animation = row(page, banner).evaluate(
                (element) =>
                    new Promise<boolean>((resolve) => {
                        const observer = new MutationObserver(() => {
                            if (
                                !element.classList.contains(
                                    'portal-record-leave-active',
                                )
                            )
                                return;
                            observer.disconnect();
                            resolve(true);
                        });
                        observer.observe(element, {
                            attributes: true,
                            attributeFilter: ['class'],
                        });
                        setTimeout(() => {
                            observer.disconnect();
                            resolve(false);
                        }, 5000);
                    }),
            );
            await save(page, 'Eliminar banner');
            expect(await animation).toBe(true);
            await expect(row(page, banner)).toHaveCount(0);
            await expect(page.getByText('Banner eliminado.')).toBeVisible();
            await capture(page, 'banner-3-borrado');
            await checkBanners();
        });

        test('productos, clientes, cotizaciones y caja guardan dentro de la pantalla', async ({
            page,
        }) => {
            test.setTimeout(120_000);
            await login(page, label);
            const product = `Producto R55 ${label}`;
            const checkProducts = await enter(page, '/admin/products');
            if (viewport.width === 1024) {
                const userMenu = page.locator(
                    '[data-test=sidebar-menu-button]',
                );
                await expect(userMenu).not.toContainText('Dueña de prueba');
                await expect(
                    page.getByText('Más filtros', { exact: true }),
                ).toBeVisible();
                await expect(page.getByLabel('Ordenar productos')).toBeHidden();
                await page.getByText('Más filtros', { exact: true }).click();
                await expect(
                    page.getByLabel('Ordenar productos'),
                ).toBeVisible();
                await page.getByText('Más filtros', { exact: true }).click();
                expect(
                    await page
                        .locator('.portal-chips')
                        .evaluate((bar) => getComputedStyle(bar).flexWrap),
                ).toBe('nowrap');
            }
            await capture(page, 'productos-lista');
            await action(page, 'Nuevo producto').click();
            await dialog(page).locator('[name=name]').fill(product);
            await dialog(page).locator('[name=sku]').fill(`R55-${label}`);
            await dialog(page)
                .locator('[name=category_id]')
                .selectOption({ index: 1 });
            await capture(page, 'producto-alta');
            await action(dialog(page), 'Precio y existencias').click();
            await dialog(page).locator('[name=price]').fill('116');
            await save(page, 'Crear producto');
            const productRow = page
                .locator(
                    '.portal-product-table tr:visible, .portal-product-compact li:visible',
                )
                .filter({ hasText: product });
            await expect(productRow).toBeVisible();
            await productRow
                .getByRole('button', { name: /Edición rápida/ })
                .click();
            await dialog(page)
                .locator('[name=name]')
                .fill(product + ' editado');
            await capture(page, 'producto-edicion');
            await action(dialog(page), 'Fotos').click();
            await dialog(page).locator('input[type=file]').setInputFiles(image);
            await expect(
                dialog(page).getByRole('button', { name: 'Borrar foto' }),
            ).toBeEnabled();
            await capture(page, 'producto-fotos');
            await action(dialog(page), 'Borrar foto').click();
            await capture(page, 'producto-borrar-foto');
            await action(dialog(page), 'Borrar foto').click();
            await expect(
                dialog(page).getByRole('button', { name: 'Borrar foto' }),
            ).toHaveCount(0);
            await save(page, 'Guardar producto');
            await expect(productRow).toContainText(product + ' editado');
            await productRow
                .getByRole('button', { name: new RegExp(product + ' editado') })
                .first()
                .click();
            await expect(dialog(page)).toContainText(product + ' editado');
            await capture(page, 'producto-detalle');
            await page.keyboard.press('Escape');
            await productRow.getByRole('checkbox').check();
            await action(page, 'Ajustar precio').click();
            await dialog(page).getByLabel('Porcentaje de ajuste').fill('10');
            await capture(page, 'producto-ajuste-precio');
            await save(page, 'Aplicar ajuste de precios');
            await expect(productRow).toContainText('$130.00');
            await action(page, 'Cambiar categoría').click();
            await dialog(page)
                .getByLabel('Categoría de destino')
                .selectOption({ index: 1 });
            await capture(page, 'producto-cambio-categoria');
            await save(page, 'Mover productos');
            await expect(productRow).toBeVisible();
            await checkProducts();

            const customer = `Cliente R55 ${label}`;
            const checkCustomers = await enter(page, '/admin/customers');
            await action(page, 'Nuevo cliente').click();
            await dialog(page).getByLabel('Nombre del contacto').fill(customer);
            await capture(page, 'cliente-alta');
            await save(page, 'Guardar cliente');
            await expect(row(page, customer)).toBeVisible();
            await action(row(page, customer), 'Editar').click();
            await dialog(page)
                .getByLabel('Nombre del contacto')
                .fill(customer + ' editado');
            await capture(page, 'cliente-edicion');
            await save(page, 'Guardar cliente');
            await expect(row(page, customer + ' editado')).toBeVisible();
            await action(row(page, customer), 'Ver').click();
            await expect(dialog(page)).toContainText(customer + ' editado');
            await capture(page, 'cliente-detalle');
            await page.keyboard.press('Escape');
            await checkCustomers();

            const checkQuotes = await enter(page, '/admin/quotes');
            await action(page, 'Nueva cotización').first().click();
            await action(dialog(page), 'Partida libre').click();
            const description = `Partida R55 ${label}`;
            await dialog(page)
                .getByRole('textbox', { name: 'Descripción de partida 1' })
                .fill(description);
            await capture(page, 'cotizacion-alta');
            await action(dialog(page), 'Nuevo cliente').click();
            await expect(page).toHaveURL(/[?&]cliente=nuevo/);
            await expect(dialog(page)).toHaveAccessibleName('Nuevo cliente');
            await dialog(page)
                .getByLabel('Nombre del contacto')
                .fill(customer + ' apilado');
            await capture(page, 'cotizacion-cliente-apilado');
            await action(dialog(page), 'Guardar cliente').click();
            await expect(dialog(page)).toHaveAccessibleName('Nueva cotización');
            await expect(
                dialog(page).getByRole('textbox', {
                    name: 'Descripción de partida 1',
                }),
            ).toHaveValue(description);
            await expect(dialog(page)).toContainText(customer + ' apilado');
            await action(dialog(page), 'Quitar partida 1').click();
            await action(dialog(page), 'Deshacer').click();
            await expect(
                dialog(page).getByRole('textbox', {
                    name: 'Descripción de partida 1',
                }),
            ).toHaveValue(description);
            await save(page, 'Guardar cotización');
            const quote = row(page, customer + ' apilado');
            await expect(quote).toBeVisible();
            await action(quote, 'Editar').click();
            await dialog(page)
                .getByLabel('Nombre del equipo (opcional)')
                .fill('Equipo editado R55');
            await capture(page, 'cotizacion-edicion');
            await save(page, 'Guardar cotización');
            await expect(quote).toContainText('Equipo editado R55');
            await quote.getByRole('button', { name: /^COT-/ }).click();
            await expect(dialog(page)).toContainText(description);
            await capture(page, 'cotizacion-detalle');
            await page.keyboard.press('Escape');
            await action(quote, 'Editar').click();
            await action(dialog(page), 'Compartir y más').click();
            await page
                .getByRole('menuitem', { name: 'Duplicar cotización' })
                .click();
            await expect(dialog(page)).toHaveAccessibleName(
                '¿Duplicar la cotización guardada?',
            );
            await capture(page, 'cotizacion-duplicar');
            await save(page, 'Duplicar cotización');
            await expect(quote).toHaveCount(2);
            await checkQuotes();

            const checkPos = await enter(page, '/admin/punto-de-venta');
            await action(page, 'Abrir caja').click();
            await dialog(page)
                .getByLabel('Fondo inicial en efectivo (MXN)')
                .fill('480');
            await capture(page, 'pos-abrir-caja');
            await save(page, 'Abrir caja');
            await expect(
                page.getByText('Caja abierta', { exact: true }),
            ).toBeVisible();
            await action(page, 'Cambiar').click();
            await action(page, 'Nuevo cliente').click();
            await dialog(page)
                .getByLabel('Nombre del contacto')
                .fill(customer + ' POS');
            await capture(page, 'pos-cliente-alta');
            await save(page, 'Guardar cliente');
            await expect(
                page.getByText(customer + ' POS', { exact: true }),
            ).toBeVisible();
            await action(page, 'Editar cliente').click();
            await dialog(page)
                .getByLabel('Nombre del contacto')
                .fill(customer + ' POS editado');
            await capture(page, 'pos-cliente-edicion');
            await save(page, 'Guardar cliente');
            await expect(
                page.getByText(customer + ' POS editado', { exact: true }),
            ).toBeVisible();
            await action(page, 'Partida libre').click();
            await page
                .getByRole('textbox', { name: 'Descripción de partida 1' })
                .fill('Adaptador pendiente');
            await action(page, 'Cerrar caja').click();
            await expect(dialog(page)).toContainText('$480.00');
            await dialog(page).getByLabel('Efectivo contado (MXN)').fill('480');
            await capture(page, 'pos-cerrar-caja');
            await save(page, 'Guardar corte y cerrar caja');
            await expect(
                page.getByText('Caja cerrada', { exact: true }),
            ).toBeVisible();
            await action(page, 'Abrir caja').click();
            await dialog(page)
                .getByLabel('Fondo inicial en efectivo (MXN)')
                .fill('0');
            await save(page, 'Abrir caja');
            await expect(
                page.getByRole('textbox', { name: 'Descripción de partida 1' }),
            ).toHaveValue('Adaptador pendiente');
            await checkPos();
        });
    });
}
