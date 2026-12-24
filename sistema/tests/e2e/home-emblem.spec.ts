import { expect, test, type Page } from '@playwright/test';

async function particleFrame(page: Page) {
    return page.locator('#scene').screenshot({
        style: `
            body * { visibility: hidden !important; }
            #scene { visibility: visible !important; mix-blend-mode: normal !important; }
        `,
    });
}

async function expectMotion(page: Page) {
    const first = await particleFrame(page);
    await page.waitForTimeout(500);
    const second = await particleFrame(page);
    expect(first.equals(second)).toBe(false);
    await test.info().attach('particulas-inicio', {
        body: first,
        contentType: 'image/png',
    });
    await test.info().attach('particulas-500ms', {
        body: second,
        contentType: 'image/png',
    });
}

for (const viewport of [
    { width: 1440, height: 900 },
    { width: 390, height: 844 },
]) {
    test.describe(`Fondo de partículas ${viewport.width}`, () => {
        test.use({ viewport });

        test('arranca en 3 s aunque load e idle no lleguen y mantiene movimiento', async ({
            page,
        }) => {
            const errors: string[] = [];
            page.on('pageerror', (error) => errors.push(error.message));
            await page.addInitScript(() => {
                window.requestIdleCallback = () => 0;
                new MutationObserver((_, observer) => {
                    if (
                        document.documentElement?.classList.contains(
                            'emblem-ready',
                        )
                    ) {
                        performance.mark('emblem-ready');
                        observer.disconnect();
                    }
                }).observe(document, {
                    subtree: true,
                    attributes: true,
                    attributeFilter: ['class'],
                });
            });
            let release!: () => void;
            const delayed = new Promise<void>((resolve) => {
                release = resolve;
            });
            let imageBlocked = false;
            await page.route('**/img/ats-computer-*.webp', async (route) => {
                imageBlocked = true;
                await delayed;
                await route.continue();
            });
            try {
                await page.goto('/', { waitUntil: 'domcontentloaded' });
                await expect(page.locator('html')).toHaveClass(/emblem-ready/, {
                    timeout: 3000,
                });
                expect(imageBlocked).toBe(true);
                const timing = await page.evaluate(() => ({
                    ready: performance.getEntriesByName('emblem-ready')[0]
                        .startTime,
                    load: (
                        performance.getEntriesByType(
                            'navigation',
                        )[0] as PerformanceNavigationTiming
                    ).loadEventEnd,
                }));
                expect(timing.ready).toBeLessThanOrEqual(3000);
                expect(timing.load).toBe(0);
                await test.info().attach('arranque', {
                    body: JSON.stringify(timing),
                    contentType: 'application/json',
                });
                const scene = page.locator('#scene');
                await expect(scene).toHaveAttribute('data-engine', /three\.js/);
                await expect(scene).toHaveAttribute(
                    'data-postprocessing',
                    'full',
                );
                await expect(scene).toHaveAttribute(
                    'data-animation-state',
                    'playing',
                );
                const count = Number(
                    await scene.getAttribute('data-particle-count'),
                );
                const expected = viewport.width === 390 ? 2800 : 11000;
                expect(count).toBeGreaterThanOrEqual(expected);
                expect(count).toBeLessThanOrEqual(expected + 1);
                await page.waitForTimeout(4000);
                await expect(page.locator('.emblem-poster')).toBeHidden();
                await expectMotion(page);
                expect(errors).toEqual([]);
            } finally {
                release();
            }
        });

        test('cambia las cuatro paletas y sigue dispersándose fuera del hero', async ({
            page,
        }) => {
            test.setTimeout(60_000);
            await page.goto('/', { waitUntil: 'domcontentloaded' });
            await expect(page.locator('html')).toHaveClass(/emblem-ready/);
            await page.locator('[data-hero-pause]').click();
            await page.waitForTimeout(4000);
            let previous = await particleFrame(page);
            for (const mode of ['rgb', 'frost', 'amber', 'ats']) {
                await page.locator(`.hero-mode[data-mode="${mode}"]`).click();
                await expect(page.locator('html')).toHaveAttribute(
                    'data-theme',
                    mode,
                );
                await page.waitForTimeout(1200);
                const frame = await particleFrame(page);
                expect(frame.equals(previous)).toBe(false);
                await test.info().attach(`paleta-${mode}`, {
                    body: frame,
                    contentType: 'image/png',
                });
                previous = frame;
            }
            await page.locator('#que-hacemos').evaluate((section) => {
                window.scrollTo(
                    0,
                    section.getBoundingClientRect().top +
                        window.scrollY +
                        window.innerHeight * 0.3,
                );
            });
            await expect
                .poll(() =>
                    page
                        .locator('.hero')
                        .evaluate(
                            (hero) => hero.getBoundingClientRect().bottom,
                        ),
                )
                .toBeLessThanOrEqual(0);
            await expect(page.locator('#scene')).toHaveAttribute(
                'data-animation-state',
                'playing',
            );
            await expect
                .poll(() =>
                    page
                        .locator('#scene')
                        .evaluate((canvas) => Number(canvas.style.opacity)),
                )
                .toBeLessThan(0.8);
            await expectMotion(page);
        });

        test('respeta movimiento reducido y conserva el póster sin WebGL', async ({
            page,
        }) => {
            await page.emulateMedia({ reducedMotion: 'reduce' });
            await page.goto('/', { waitUntil: 'domcontentloaded' });
            await expect(page.locator('html')).toHaveClass(/emblem-ready/);
            await expect(page.locator('#scene')).toHaveAttribute(
                'data-animation-state',
                'static',
            );
            await page.waitForTimeout(500);
            const first = await particleFrame(page);
            await page.waitForTimeout(500);
            expect(first.equals(await particleFrame(page))).toBe(true);

            await page.addInitScript(() => {
                const getContext = Object.getOwnPropertyDescriptor(
                    HTMLCanvasElement.prototype,
                    'getContext',
                )!.value as HTMLCanvasElement['getContext'];
                HTMLCanvasElement.prototype.getContext = new Proxy(getContext, {
                    apply(getContext, canvas, args: [string, ...unknown[]]) {
                        if (args[0].startsWith('webgl')) return null;
                        return Reflect.apply(getContext, canvas, args);
                    },
                });
            });
            await page.reload({ waitUntil: 'networkidle' });
            await expect(page.locator('html')).toHaveClass(/no-webgl/);
            await expect(page.locator('html')).not.toHaveClass(/emblem-ready/);
            await expect(page.locator('.emblem-poster')).toBeVisible();
        });
    });
}
