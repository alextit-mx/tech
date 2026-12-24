import { expect, test, type Page } from '@playwright/test';

async function visibleTextModes(page: Page) {
    return page.locator('.hero-slide').evaluateAll((slides) =>
        slides
            .filter((slide) =>
                [...slide.querySelectorAll<HTMLElement>('*')].some(
                    (element) =>
                        [...element.childNodes].some(
                            (node) =>
                                node.nodeType === Node.TEXT_NODE &&
                                node.textContent?.trim(),
                        ) &&
                        element.checkVisibility({
                            checkOpacity: true,
                            checkVisibilityCSS: true,
                        }),
                ),
            )
            .map((slide) => (slide as HTMLElement).dataset.mode),
    );
}

for (const viewport of [
    { width: 390, height: 844 },
    { width: 1440, height: 900 },
]) {
    test.describe(`Hero inicial ${viewport.width}`, () => {
        test.use({ viewport });

        test('el HTML muestra solo ATS mientras los módulos tardan en cargar', async ({
            page,
        }) => {
            let release!: () => void;
            const delayed = new Promise<void>((resolve) => {
                release = resolve;
            });
            await page.route('**/build/**/*.js', async (route) => {
                await delayed;
                await route.continue();
            });
            try {
                await page.goto('/', { waitUntil: 'commit' });
                await expect(page.locator('.hero-h').first()).toBeVisible();
                for (let sample = 0; sample < 6; sample++) {
                    expect(await visibleTextModes(page)).toEqual(['ats']);
                    await expect(
                        page.locator('.hero-slide.is-active .lede'),
                    ).toBeVisible();
                    await expect(
                        page.locator('.hero-slide.is-active .actions'),
                    ).toBeVisible();
                    await page.waitForTimeout(400);
                }
            } finally {
                release();
            }
            await expect(page.locator('.hero')).toHaveAttribute(
                'data-autoplay-state',
                /playing|paused/,
            );
        });

        test('el CSS crítico mantiene una sola diapositiva sin CSS externo ni módulos', async ({
            page,
        }) => {
            await page.route(/\.(?:css|js)(?:\?|$)/, (route) => route.abort());
            await page.goto('/', { waitUntil: 'domcontentloaded' });
            expect(await visibleTextModes(page)).toEqual(['ats']);
        });

        test('cambiar durante el primer armado no deja texto de la diapositiva anterior', async ({
            page,
        }) => {
            await page.goto('/', { waitUntil: 'domcontentloaded' });
            await expect(
                page.locator('.hero-slide.is-active .is-installing'),
            ).toHaveCount(1);
            for (const mode of ['rgb', 'frost', 'amber', 'ats']) {
                await page.locator(`.hero-mode[data-mode="${mode}"]`).click();
                await expect.poll(() => visibleTextModes(page)).toEqual([mode]);
                await page.waitForTimeout(150);
                expect(await visibleTextModes(page)).toEqual([mode]);
            }
        });
    });
}
