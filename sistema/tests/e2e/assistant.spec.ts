import { expect, test } from '@playwright/test';

// OpenAI nunca se llama: la respuesta del servidor se simula para revisar la interfaz del chat.
const reply = {
    reply: 'Te recomiendo **esta tarjeta**:\n- Buena para 1080p\n- Entrega inmediata\n<img src=x onerror="window.__xss=1">',
    cards: [
        {
            kind: 'product',
            name: 'Tarjeta de video RTX 5060 8GB',
            price: 7999,
            availability: 'Entrega inmediata',
            url: '/producto/rtx-5060',
            image: null,
            parts: [],
        },
        {
            kind: 'build',
            name: 'Armado sugerido · Gaming 1080p',
            price: 21450,
            availability: null,
            url: '/arma-tu-pc',
            image: null,
            parts: ['procesador: Ryzen 5 7600', 'tarjeta de video: RTX 5060'],
        },
    ],
    quote: {
        folio: 'COT-2026-0042',
        total: 21450,
        url: '/cotizacion/abc',
        pdf: '/cotizacion/abc/pdf',
        pdf_anexos: '/cotizacion/abc/pdf-anexos',
        whatsapp: 'https://wa.me/525549114435',
        precios_pendientes: false,
    },
    limited: false,
};

for (const [name, viewport] of [
    ['1440', { width: 1440, height: 900 }],
    ['390', { width: 390, height: 844 }],
] as const) {
    test(`asistente: el personaje invita a chatear con su globo y no tapa "Acceso del personal" (${name})`, async ({
        page,
    }) => {
        await page.clock.install();
        await page.setViewportSize(viewport);
        await page.goto('/contacto');
        // Sin botón de minimizar en el personaje: siempre a tamaño completo.
        await expect(page.locator('[data-assistant-collapse]')).toHaveCount(0);
        const avatar = page.locator('.assistant-avatar');
        expect((await avatar.boundingBox())?.width ?? 0).toBeGreaterThan(100);
        // El globo de pensamiento aparece, alterna frases y se oculta solo.
        const thought = page.locator('[data-assistant-thought]');
        await page.clock.fastForward('00:02');
        await expect(thought).toHaveClass(/is-visible/);
        await expect(thought).toContainText('Chatea conmigo');
        await page.clock.fastForward('00:06');
        await expect(thought).not.toHaveClass(/is-visible/);
        await page.clock.fastForward('00:06');
        await expect(thought).toHaveClass(/is-visible/);
        await expect(thought).toContainText('¿Te ayudo a armar tu PC?');
        const staff = page.locator('.site-footer .staff-access');
        await staff.scrollIntoViewIfNeeded();
        // Con el pie a la vista el globo se oculta; el centro del enlace debe ser el propio enlace.
        await expect(thought).not.toHaveClass(/is-visible/);
        await expect
            .poll(() =>
                staff.evaluate((link) => {
                    const box = link.getBoundingClientRect();
                    const hit = document.elementFromPoint(
                        box.left + box.width / 2,
                        box.top + box.height / 2,
                    );
                    return link.contains(hit);
                }),
            )
            .toBe(true);

        // Arriba vuelve a salir y la nube abre el chat.
        await page.evaluate(() => window.scrollTo(0, 0));
        // El IntersectionObserver avisa en el siguiente cuadro real, no con el reloj simulado.
        await page.waitForTimeout(300);
        await page.clock.fastForward('00:08');
        await expect(thought).toHaveClass(/is-visible/);
        await thought.locator('.assistant-thought-cloud').click();
        await expect(page.locator('#assistant')).toBeVisible();
    });
}

test('asistente: la rueda del mouse mueve los mensajes y no la portada (Lenis)', async ({
    page,
}) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const long = Array.from({ length: 40 }, (_, i) => `- Opción ${i + 1}`).join(
        '\n',
    );
    await page.route('**/asistente/mensaje', (route) =>
        route.fulfill({ json: { ...reply, reply: long, quote: null } }),
    );
    await page.goto('/');
    await page.locator('.assistant-fab').click();
    const panel = page.locator('#assistant');
    await panel.locator('textarea').fill('Muchas opciones');
    await panel.locator('textarea').press('Enter');
    await expect(panel.locator('.assistant-bubble li')).toHaveCount(40);

    const log = panel.locator('.assistant-log');
    await expect
        .poll(() => log.evaluate((el) => el.scrollHeight > el.clientHeight))
        .toBe(true);
    const before = await log.evaluate((el) => el.scrollTop);
    const pageBefore = await page.evaluate(() => window.scrollY);
    await log.hover();
    await page.mouse.wheel(0, -600);
    await expect
        .poll(() => log.evaluate((el) => el.scrollTop))
        .toBeLessThan(before);
    expect(await page.evaluate(() => window.scrollY)).toBe(pageBefore);
});

for (const mode of ['ats', 'rgb'] as const) {
    for (const [name, viewport] of [
        ['1440', { width: 1440, height: 900 }],
        ['390', { width: 390, height: 844 }],
    ] as const) {
        test(`asistente: abre, conversa, muestra tarjetas y cotización (${mode}, ${name})`, async ({
            page,
        }) => {
            await page.setViewportSize(viewport);
            let sent: Record<string, unknown> | null = null;
            await page.route('**/asistente/mensaje', async (route) => {
                sent = route.request().postDataJSON();
                await route.fulfill({ json: reply });
            });
            await page.goto(`/contacto?modo=${mode}`);
            await expect(page.locator('html')).toHaveAttribute(
                'data-theme',
                mode,
            );
            if (mode === 'rgb') {
                // Un instante del ciclo real para comparar las capturas con la misma paleta.
                await page.addStyleTag({
                    content:
                        "html[data-theme='rgb'] { animation-delay: -5s; animation-play-state: paused; }",
                });
            }

            const fab = page.locator('.assistant-fab');
            await expect(fab).toBeVisible();
            await page.screenshot({
                path: `/tmp/r49/asistente-cerrado-${mode}-${name}.png`,
            });
            await fab.click();
            const panel = page.locator('#assistant');
            await expect(panel).toBeVisible();
            await expect(
                panel.locator('.assistant-msg.is-assistant').first(),
            ).toContainText('asistente de Tech Computer');
            await expect(panel.locator('.assistant-chip')).toHaveCount(4);
            await expect(panel).toHaveCSS('opacity', '1');
            await expect(panel).toHaveCSS(
                'background-color',
                /^rgb\(\d+, \d+, \d+\)$/,
            );
            await expect(panel).toHaveCSS('backdrop-filter', 'none');
            await expect(panel.locator('textarea')).toBeFocused();
            const bounds = await panel.boundingBox();
            expect(bounds!.x).toBeGreaterThanOrEqual(0);
            expect(bounds!.y).toBeGreaterThanOrEqual(0);
            expect(bounds!.x + bounds!.width).toBeLessThanOrEqual(
                viewport.width,
            );
            expect(bounds!.y + bounds!.height).toBeLessThanOrEqual(
                viewport.height,
            );
            await page.screenshot({
                path: `/tmp/r49/asistente-bienvenida-${mode}-${name}.png`,
            });

            await panel
                .locator('textarea')
                .fill('Quiero una PC gamer para 1080p');
            await panel.locator('textarea').press('Enter');
            await expect(panel.locator('.assistant-quote-folio')).toHaveText(
                'COT-2026-0042',
            );
            expect(sent).toMatchObject({
                mensaje: 'Quiero una PC gamer para 1080p',
            });

            const answer = panel.locator('.assistant-msg.is-assistant').last();
            await expect(answer.locator('.assistant-bubble strong')).toHaveText(
                'esta tarjeta',
            );
            await expect(answer.locator('.assistant-bubble li')).toHaveCount(2);
            await expect(answer.locator('.assistant-bubble img')).toHaveCount(
                0,
            );
            expect(
                await page.evaluate(
                    () => (window as unknown as { __xss?: number }).__xss,
                ),
            ).toBeUndefined();
            await expect(answer.locator('.assistant-card')).toHaveCount(2);
            await expect(
                answer.locator('.assistant-card').first(),
            ).toContainText('$7,999.00');
            await expect(
                answer.getByRole('link', { name: 'Descargar PDF' }),
            ).toHaveAttribute('href', /\/cotizacion\/abc\/pdf$/);
            await expect(
                answer.getByRole('link', {
                    name: 'PDF con fichas',
                    exact: true,
                }),
            ).toHaveAttribute('href', /\/cotizacion\/abc\/pdf-anexos$/);
            await page.screenshot({
                path: `/tmp/r49/asistente-cotizacion-${mode}-${name}.png`,
            });

            await answer.locator('.assistant-cards').scrollIntoViewIfNeeded();
            await page.screenshot({
                path: `/tmp/r49/asistente-productos-armado-${mode}-${name}.png`,
            });

            await page.keyboard.press('Escape');
            await expect(panel).toBeHidden();
            await expect(fab).toBeVisible();
            await expect(fab).toBeFocused();
        });
    }
}

for (const mode of ['ats', 'rgb', 'frost', 'amber'] as const) {
    test(`asistente: disponibilidad, foco y movimiento reducido (${mode})`, async ({
        page,
    }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.emulateMedia({ reducedMotion: 'reduce' });
        let respond!: () => void;
        const responseReady = new Promise<void>((resolve) => {
            respond = resolve;
        });
        await page.route('**/asistente/mensaje', async (route) => {
            await responseReady;
            await route.fulfill({
                json: {
                    ...reply,
                    cards: [
                        'Entrega inmediata',
                        'Disponible en 24 horas',
                        'Sobre pedido',
                    ].map((availability) => ({
                        ...reply.cards[0],
                        name: 'PC gamer ATS',
                        image: '/img/ats-computer-224.webp',
                        availability,
                    })),
                },
            });
        });
        await page.route('**/asistente/reiniciar', (route) =>
            route.fulfill({ json: {} }),
        );
        await page.goto(`/contacto?modo=${mode}`);
        await expect(page.locator('#assistant')).toHaveCount(0);
        const fab = page.locator('.assistant-fab');
        expect(
            await fab.evaluate((el) =>
                parseFloat(getComputedStyle(el).transitionDuration),
            ),
        ).toBeLessThan(0.001);
        await fab.click();
        const panel = page.locator('#assistant');
        expect(
            await panel.evaluate((el) =>
                parseFloat(getComputedStyle(el).transitionDuration),
            ),
        ).toBeLessThan(0.001);
        await panel.locator('.assistant-chip').first().click();
        await expect(panel.locator('.assistant-processing')).toHaveText(
            'Preparando tu respuesta…',
        );
        await expect(panel.locator('.assistant-send')).toBeDisabled();
        await expect(panel.locator('.assistant-dots i').first()).toHaveCSS(
            'animation-name',
            'none',
        );
        respond();
        await expect(panel.locator('.assistant-stock.is-ready')).toHaveText(
            'Entrega inmediata',
        );
        await expect(panel.locator('.assistant-stock.is-soon')).toHaveText(
            'Disponible en 24 horas',
        );
        await expect(panel.locator('.assistant-stock.is-order')).toHaveText(
            'Sobre pedido',
        );
        await expect(panel.locator('.assistant-card img')).toHaveCount(3);
        await expect(panel.locator('textarea')).toBeFocused();

        await panel.locator('.assistant-cards').scrollIntoViewIfNeeded();
        await expect
            .poll(() =>
                panel
                    .locator('.assistant-card img')
                    .first()
                    .evaluate(
                        (image) => (image as HTMLImageElement).naturalWidth,
                    ),
            )
            .toBeGreaterThan(0);
        await page.screenshot({
            path: `/tmp/r49/asistente-disponibilidad-${mode}-390.png`,
        });

        const controls = await panel
            .locator('button, a, textarea')
            .evaluateAll((elements) =>
                elements
                    // Solo controles visibles (la confirmación de terminar está oculta).
                    .filter((element) => element.getClientRects().length > 0)
                    .map((element) => {
                        const rect = element.getBoundingClientRect();
                        return { width: rect.width, height: rect.height };
                    }),
            );
        for (const control of controls) {
            expect(control.width).toBeGreaterThanOrEqual(44);
            expect(control.height).toBeGreaterThanOrEqual(44);
        }
        await expect(panel.locator('.assistant-log')).toHaveJSProperty(
            'scrollWidth',
            await panel
                .locator('.assistant-log')
                .evaluate((el) => el.clientWidth),
        );
        // La X termina la conversación previa confirmación; al reabrir empieza de cero.
        await panel
            .getByRole('button', { name: 'Terminar conversación' })
            .click();
        await expect(panel.locator('.assistant-confirm')).toBeVisible();
        await panel.locator('[data-end-yes]').click();
        await expect(panel).toBeHidden();
        await fab.click();
        await expect(panel.locator('.assistant-chip')).toHaveCount(4);
        await expect(panel.locator('.assistant-card')).toHaveCount(0);
        await expect(panel.locator('textarea')).toBeFocused();
    });
}

test('asistente: minimizar conserva la conversación y la inactividad la cierra', async ({
    page,
}) => {
    await page.clock.install();
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.route('**/asistente/mensaje', (route) =>
        route.fulfill({ json: { ...reply, quote: null } }),
    );
    await page.goto('/contacto');
    await page.locator('.assistant-fab').click();
    const panel = page.locator('#assistant');
    await panel.locator('textarea').fill('Busca una RTX 5060');
    await panel.locator('textarea').press('Enter');
    await expect(panel.locator('.assistant-card')).toHaveCount(2);

    // Minimizar: se oculta y al reabrir sigue la misma conversación.
    await panel.getByRole('button', { name: 'Minimizar asistente' }).click();
    await expect(panel).toBeHidden();
    await page.locator('.assistant-fab').click();
    await expect(panel.locator('.assistant-card')).toHaveCount(2);

    // 5 min sin respuesta: pregunta si sigue en línea (sin llamar a la IA).
    await page.clock.fastForward('05:01');
    await expect(panel.locator('.assistant-msg.is-system')).toContainText(
        '¿Sigues en línea?',
    );
    // 10 min: se cierra y queda lista una conversación nueva.
    await page.clock.fastForward('05:00');
    await expect(panel.locator('.assistant-msg.is-system')).toContainText(
        'inactividad',
    );
    await expect(panel.locator('.assistant-card')).toHaveCount(0);
    await expect(panel.locator('.assistant-chip')).toHaveCount(4);
});
