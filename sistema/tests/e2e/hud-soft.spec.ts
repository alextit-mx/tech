import { expect, test } from '@playwright/test';

for (const width of [390, 1440]) {
    for (const mode of ['ats', 'rgb', 'frost', 'amber']) {
        test(`HUD suave: tarjetas, foco y encabezado ${mode} a ${width}px`, async ({
            page,
        }) => {
            await page.setViewportSize({ width, height: 900 });
            await page.goto(`/buscar?q=R43-TEST&modo=${mode}`);
            await expect(page.locator('html')).toHaveAttribute(
                'data-theme',
                mode,
            );
            const card = page.locator('.p-card.hud-soft-card').first();
            await expect(card).toBeVisible();
            await expect(card).toHaveCSS('border-radius', '18px');
            await expect(card).toHaveCSS('clip-path', 'none');
            await expect(card).toHaveCSS('backdrop-filter', 'none');
            await expect(page.locator('.site-header')).toHaveCSS(
                'backdrop-filter',
                'none',
            );
            await expect(page.locator('.assistant-fab')).toHaveCSS(
                'border-radius',
                '18px',
            );
            if (width === 390) {
                await page.locator('.nav-toggle').click();
                await expect(page.locator('.site-nav')).toBeVisible();
                const links = await page
                    .locator('.site-nav a')
                    .evaluateAll((elements) =>
                        elements.map((el) => el.getBoundingClientRect().height),
                    );
                expect(links.every((height) => height >= 44)).toBe(true);
            } else {
                await expect(
                    page.locator('.site-nav .nav-search'),
                ).toBeHidden();
            }
            expect(
                await page.evaluate(
                    () => document.documentElement.scrollWidth <= innerWidth,
                ),
            ).toBe(true);
            const link = card.locator('h3 a');
            await expect
                .poll(() =>
                    link.evaluate((el) => el.getBoundingClientRect().height),
                )
                .toBeGreaterThanOrEqual(44);
            await link.focus();
            await expect(link).toBeFocused();
            await expect(card).toHaveCSS('outline-style', 'solid');
        });
    }
}

test('HUD suave: movimiento reducido mantiene el chat y elimina la elevación', async ({
    page,
}) => {
    await page.route('**/asistente/mensaje', (route) =>
        route.fulfill({
            json: {
                reply: 'Revisamos tu equipo.',
                cards: [],
                quote: null,
                limited: false,
            },
        }),
    );
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto('/contacto?modo=frost');
    await page.locator('.assistant-fab').hover();
    await expect(page.locator('.assistant-fab')).toHaveCSS(
        'transform',
        'matrix(1, 0, 0, 1, 0, 0)',
    );
    await page.locator('.assistant-fab').click();
    await expect(page.locator('#assistant')).toBeVisible();
    await expect(page.locator('#assistant')).toHaveCSS('clip-path', 'none');
    await expect(page.locator('#assistant')).toHaveCSS('border-radius', '18px');
    await expect(page.locator('.assistant-chip').first()).toHaveCSS(
        'border-radius',
        '999px',
    );
    await expect(page.locator('[data-minimize]')).toBeVisible();
    await page.locator('.assistant textarea').fill('Busco una PC');
    await page.locator('.assistant textarea').press('Enter');
    await expect(page.locator('.assistant-log')).toContainText(
        'Revisamos tu equipo.',
    );
    await page.locator('[data-close]').click();
    await expect(page.locator('.assistant-confirm')).toBeVisible();
});
