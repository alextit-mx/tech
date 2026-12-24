import { expect, test } from '@playwright/test';

for (const [width, height] of [
    [390, 844],
    [768, 1024],
    [1440, 900],
    [1920, 1080],
]) {
    test(`PC gamer: encuadre, imagen prioritaria y navegación a ${width}px`, async ({
        page,
    }) => {
        await page.setViewportSize({ width, height });
        await page.goto('/pc-gamer');
        const hero = page.locator('[data-gamer-hero]');
        const picture = hero.locator('picture');
        await expect(picture.locator('img')).toHaveAttribute('alt', '');
        await expect(picture.locator('img')).toHaveAttribute(
            'fetchpriority',
            'high',
        );
        await expect
            .poll(() =>
                picture.locator('img').evaluate((el: HTMLImageElement) => ({
                    loaded: el.complete && el.naturalWidth > 0,
                    format: el.currentSrc.split('.').at(-1),
                })),
            )
            .toEqual({ loaded: true, format: 'avif' });
        await expect
            .poll(() =>
                page.evaluate(() =>
                    [...document.fonts].some(
                        (font) =>
                            font.family === 'Barlow' &&
                            font.weight === '400' &&
                            font.status === 'loaded',
                    ),
                ),
            )
            .toBe(true);
        const preload = page.locator('link[rel="preload"][as="image"]');
        await expect(preload).toHaveAttribute(
            'imagesrcset',
            (await picture
                .locator('source[type="image/avif"]')
                .getAttribute('srcset'))!,
        );
        const geometry = await hero.evaluate((el) => {
            const image = el.querySelector('img')!.getBoundingClientRect();
            const svg = el
                .querySelector('.gamer-hero-effects')!
                .getBoundingClientRect();
            const cards = document
                .querySelector('.gamer-console > a')!
                .getBoundingClientRect();
            const heading = el.querySelector('h1')!;
            return {
                aligned:
                    Math.abs(image.x - svg.x) < 1 &&
                    Math.abs(image.y - svg.y) < 1 &&
                    Math.abs(image.width - svg.width) < 1 &&
                    Math.abs(image.height - svg.height) < 1,
                cardsBelow: cards.top >= el.getBoundingClientRect().bottom,
                headingLines:
                    heading.getBoundingClientRect().height /
                    parseFloat(getComputedStyle(heading).lineHeight),
                overflow: document.documentElement.scrollWidth > innerWidth,
            };
        });
        expect(geometry.aligned).toBe(true);
        expect(geometry.cardsBelow).toBe(true);
        expect(geometry.overflow).toBe(false);
        expect(geometry.headingLines).toBeLessThanOrEqual(2.05);
        await expect(hero.locator('.btn-primary')).toHaveAttribute(
            'href',
            '/tienda/pcs-armadas',
        );
        await page.locator('.gamer-console > a').first().click();
        await expect(page).toHaveURL(/#disponibles$/);
        await expect(hero).toHaveAttribute('data-motion', 'paused');
    });
}

test('PC gamer: pausa, scroll, pestaña oculta y cambio de movimiento reducido', async ({
    page,
}) => {
    await page.goto('/pc-gamer?modo=rgb');
    const hero = page.locator('[data-gamer-hero]');
    const control = page.locator('[data-gamer-motion]');
    await expect(hero).toHaveAttribute('data-motion', 'running');
    await control.focus();
    await expect(control).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(hero).toHaveAttribute('data-motion', 'paused');
    await expect(control).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('html')).toHaveCSS(
        'animation-play-state',
        'paused',
    );
    await page.getByRole('button', { name: 'Reanudar animación' }).click();
    await expect(hero).toHaveAttribute('data-motion', 'running');

    // Playwright mantiene las pestañas visibles; se ejercita el evento Page Visibility.
    await page.evaluate(() => {
        Object.defineProperty(document, 'hidden', {
            configurable: true,
            value: true,
        });
        document.dispatchEvent(new Event('visibilitychange'));
    });
    await expect(hero).toHaveAttribute('data-motion', 'paused');
    await expect(hero.locator('.gamer-hero-drift')).toHaveCSS(
        'animation-play-state',
        'paused',
    );
    await page.evaluate(() => {
        Reflect.deleteProperty(document, 'hidden');
        document.dispatchEvent(new Event('visibilitychange'));
    });
    await expect(hero).toHaveAttribute('data-motion', 'running');

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await expect(hero.locator('.gamer-hero-drift')).toHaveCSS(
        'animation-name',
        'none',
    );
    await expect(hero.locator('.gamer-embers')).toBeHidden();
    await expect(hero.locator('.gamer-laser')).toBeHidden();
    await expect(hero.locator('[data-gamer-motion]')).toBeHidden();
    await expect(hero).toHaveAttribute('data-motion', 'paused');
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await expect(hero).toHaveAttribute('data-motion', 'running');
    await page.locator('#faq-title').scrollIntoViewIfNeeded();
    await expect(hero).toHaveAttribute('data-motion', 'paused');
    await hero.scrollIntoViewIfNeeded();
    await expect(hero).toHaveAttribute('data-motion', 'running');
});

test('PC gamer: contenido y accesos disponibles sin JavaScript', async ({
    browser,
}) => {
    const context = await browser.newContext({
        javaScriptEnabled: false,
        viewport: { width: 390, height: 844 },
    });
    const page = await context.newPage();
    await page.goto('/pc-gamer');
    await expect(page.locator('h1')).toHaveText(
        'PC Gamer armadas y a tu medida',
    );
    await expect(page.locator('.gamer-hero .btn-primary')).toBeVisible();
    await expect(page.locator('[data-gamer-motion]')).toBeHidden();
    await expect(page.locator('[data-gamer-hero]')).toHaveAttribute(
        'data-motion',
        'paused',
    );
    await context.close();
});

for (const mode of ['ats', 'rgb', 'frost', 'amber']) {
    test(`PC gamer: contraste y foco del CTA en ${mode}`, async ({ page }) => {
        await page.goto(`/pc-gamer?modo=${mode}`);
        const action = page.locator('.gamer-hero .btn-primary');
        await action.focus();
        await expect(action).toHaveCSS('outline-style', 'solid');
        for (const hue of mode === 'rgb'
            ? [350, 410, 470, 530, 590, 650]
            : [350]) {
            await page.locator('html').evaluate((el, value) => {
                el.style.animation = 'none';
                el.style.setProperty('--hue', String(value));
            }, hue);
            const contrast = await action.evaluate((el) => {
                const canvas = document.createElement('canvas');
                canvas.width = canvas.height = 1;
                const context = canvas.getContext('2d')!;
                const luminance = (color: string) => {
                    context.fillStyle = color;
                    context.fillRect(0, 0, 1, 1);
                    const rgb = [...context.getImageData(0, 0, 1, 1).data]
                        .slice(0, 3)
                        .map((value) => {
                            const channel = value / 255;
                            return channel <= 0.04045
                                ? channel / 12.92
                                : ((channel + 0.055) / 1.055) ** 2.4;
                        });
                    return rgb[0] * 0.2126 + rgb[1] * 0.7152 + rgb[2] * 0.0722;
                };
                const style = getComputedStyle(el);
                const text = luminance(style.color);
                const background = luminance(style.backgroundColor);
                return (
                    (Math.max(text, background) + 0.05) /
                    (Math.min(text, background) + 0.05)
                );
            });
            expect(contrast).toBeGreaterThanOrEqual(4.5);
        }
        await expect(page.locator('.gamer-hero-color')).toHaveCSS(
            'filter',
            mode === 'ats' ? 'none' : /hue-rotate/,
        );
    });
}
