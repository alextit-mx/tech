/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { describe, expect, it } from 'vitest';
import { Printer, renderOfflineTicket } from './escpos';
import { catalog, draft } from './offline.fixture';
const fixture = JSON.parse(
    readFileSync(
        new URL('../../../tests/fixtures/pos/printer.json', import.meta.url),
        'utf8',
    ),
) as Record<string, string>;

describe('ESC/POS sin conexión', () => {
    for (const width of [58, 80] as const) {
        for (const page of ['1252', '850', '858'] as const) {
            it(`coincide byte por byte con Printer.php: ${width} mm / CP${page}`, () => {
                const p = new Printer(width, page);
                p.align(1)
                    .bold(true)
                    .line('Tech Computer')
                    .bold(false)
                    .align(0)
                    .separator()
                    .line('ñ á é í ó ú ü ¿ ¡ $ × · — –')
                    .line(
                        'Descripción suficientemente larga para ocupar varias líneas en ambos papeles',
                    )
                    .pair('Efectivo recibido', '$20,000.00')
                    .pair('Cambio', '$2,729.83');
                expect(btoa(p.finish(true))).toBe(fixture[`${width}-${page}`]);
            });
        }
        it(`imprime provisional, partidas, pagos, QR ráster, corte y pulso: ${width} mm`, () => {
            const sale = draft();
            sale.items[0] = { ...sale.items[0], serials: ['SERIE-001'] };
            const logo = '\x1dv0\x00\x01\x00\x01\x00\x80\n';
            const bytes = atob(
                renderOfflineTicket(
                    sale,
                    {
                        ...catalog.ticket,
                        logos: { '384': btoa(logo), '576': btoa(logo) },
                    },
                    width,
                ),
            );
            expect(bytes).toContain('Folio provisional');
            expect(bytes.replace(/\n/g, ' ')).toContain(sale.offline_ref);
            expect(bytes).toContain('Cliente: P');
            expect(bytes).toContain('SERIE-001');
            expect(bytes).toContain('$116.00');
            expect(bytes).toContain('$84.00');
            expect(bytes).toContain('-'.repeat(width === 58 ? 32 : 48));
            expect(bytes).toContain(logo);
            expect(bytes.split('\x1dv0\x00')).toHaveLength(3);
            expect(bytes.endsWith('\x1dVB\x00\x1bp\x00\x19\xfa')).toBe(true);
            expect(
                atob(
                    renderOfflineTicket(sale, catalog.ticket, width, false),
                ).endsWith('\x1dVB\x00'),
            ).toBe(true);
            sale.payments = [
                {
                    method: 'credit',
                    amount: 116,
                    received: null,
                    reference: 'AP-123',
                },
            ];
            const card = atob(renderOfflineTicket(sale, catalog.ticket, width));
            expect(card).toContain('Referencia: AP-123');
            expect(card.endsWith('\x1dVB\x00')).toBe(true);
        });
    }
    it('el QR ráster se decodifica con la biblioteca PHP independiente y corrección M', () => {
        const url = catalog.ticket.public_url + '/' + 'AB23'.repeat(10);
        const p = new Printer();
        p.qr(url);
        const raster = p.finish().slice(11, -7);
        const result = spawnSync(
            'bin/php',
            ['tests/fixtures/pos/decode-qr.php'],
            { input: btoa(raster), encoding: 'utf8' },
        );
        expect(result.status, result.stderr).toBe(0);
        expect(JSON.parse(result.stdout)).toEqual({ url, ecc: 'M' });
    });
    it('el descuento prorrateado conserva los mismos centavos e IVA que el servidor', () => {
        const sale = draft();
        sale.items = Array.from({ length: 3 }, () => ({
            ...sale.items[0],
            unit_price: 0.05,
        }));
        sale.discount = 0.02;
        sale.payments = [
            { method: 'cash', amount: 0.13, received: 1, reference: '' },
        ];
        const bytes = atob(renderOfflineTicket(sale, catalog.ticket));
        expect(bytes).toMatch(/Subtotal +\$0\.10/);
        expect(bytes).toMatch(/IVA \(16 %\) +\$0\.03/);
        expect(bytes).toContain('$0.13');
    });
    it('sanea texto para impedir comandos inyectados', () => {
        const p = new Printer();
        p.line('Nombre\x1bp\x00\x19\xfa\x1dVB\x00');
        expect(p.finish()).not.toContain('\x1bp');
        expect(p.encode('ñ á é í ó ú ü ¿ ¡ €')).not.toContain('?');
        expect(new Printer(58, '858').encode('€')).toBe('\xd5');
    });
});
