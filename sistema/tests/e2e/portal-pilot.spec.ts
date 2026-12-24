import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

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

test('busca los tres tipos de registros y aplica los permisos del vendedor', async ({
    page,
}) => {
    await login(page);
    const trigger = page.getByRole('button', { name: 'Búsqueda rápida' });
    await trigger.focus();
    await page.keyboard.press('Control+k');
    const dialog = page.getByRole('dialog', { name: 'Búsqueda rápida' });
    const input = dialog.getByRole('combobox');
    await expect(input).toBeFocused();
    await expect(
        dialog.getByRole('option', { name: 'Nueva cotización' }),
    ).toBeVisible();
    await expect(
        dialog.getByRole('option', { name: 'Abrir caja' }),
    ).toBeVisible();
    await expect(
        dialog.getByRole('option', { name: 'Usuarios', exact: true }),
    ).toHaveCount(0);
    await expect(page.getByText('Margen estimado')).toHaveCount(0);

    await input.fill('R43-TEST');
    await expect(
        dialog.getByRole('option', { name: /Memoria sin conexión/ }),
    ).toBeVisible();
    await input.fill('José');
    await expect(
        dialog.getByRole('option', { name: /José Álvarez 555/ }),
    ).toBeVisible();
    await input.fill('COT-R44-TEST');
    await expect(
        dialog.getByRole('option', { name: /COT-R44-TEST/ }),
    ).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(trigger).toBeFocused();

    await page.keyboard.press('Meta+k');
    await input.fill('COT-R44-TEST');
    await expect(
        dialog.getByRole('option', { name: /COT-R44-TEST/ }),
    ).toBeVisible();
    await input.press('ArrowDown');
    await expect(dialog.getByRole('option', { selected: true })).toHaveText(
        /COT-R44-TEST/,
    );
    await input.press('Enter');
    await expect(
        page.getByRole('heading', { name: 'COT-R44-TEST' }),
    ).toBeVisible();
    await expect(page.getByText('Margen guardado')).toHaveCount(0);
});

test('la navegación táctil y la edición rápida devuelven el foco', async ({
    browser,
    baseURL,
}) => {
    const context = await browser.newContext({
        baseURL,
        viewport: { width: 820, height: 1180 },
        hasTouch: true,
    });
    const page = await context.newPage();
    try {
        await login(page);
        const sidebar = page.getByRole('button', {
            name: 'Alternar navegación',
        });
        await sidebar.tap();
        const navigation = page.getByRole('navigation', {
            name: 'Navegación principal',
        });
        await expect(navigation).toBeVisible();
        // El menú va en grupos plegables: primero se abre «Catálogo».
        await navigation.getByRole('button', { name: /^Catálogo/ }).tap();
        await navigation
            .getByRole('link', { name: 'Productos', exact: true })
            .tap();
        await expect(
            page.getByRole('heading', { name: 'Productos', exact: true }),
        ).toBeVisible();
        await expect(navigation).toBeHidden();
        const edit = page.getByRole('button', {
            name: 'Edición rápida de Memoria sin conexión',
        });
        expect((await edit.boundingBox())?.height).toBeGreaterThanOrEqual(44);
        await edit.focus();
        await edit.press('Enter');
        await expect(
            page.getByRole('dialog', { name: 'Memoria sin conexión' }),
        ).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(edit).toBeFocused();
    } finally {
        await context.close();
    }
});

test('las partidas se reordenan y se recuperan con Deshacer', async ({
    page,
}) => {
    await login(page);
    await page.goto('/admin/quotes/create');
    const add = page.getByRole('button', { name: 'Partida libre' });
    await add.click();
    const first = page.getByRole('textbox', {
        name: 'Descripción de partida 1',
    });
    await expect(first).toBeFocused();
    await first.fill('Cable HDMI');
    await add.click();
    const second = page.getByRole('textbox', {
        name: 'Descripción de partida 2',
    });
    await second.fill('Adaptador USB');
    await page.getByRole('button', { name: 'Bajar partida 1' }).click();
    await expect(first).toHaveValue('Adaptador USB');
    await expect(second).toHaveValue('Cable HDMI');
    await page.getByRole('button', { name: 'Quitar partida 1' }).click();
    await expect(first).toHaveValue('Cable HDMI');
    await page.getByRole('button', { name: 'Deshacer', exact: true }).click();
    await expect(first).toHaveValue('Adaptador USB');
    await expect(second).toHaveValue('Cable HDMI');
});
