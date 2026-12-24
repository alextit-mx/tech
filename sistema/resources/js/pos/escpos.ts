import qrcode from 'qrcode-generator';
import { codepages } from './codepages';
import type { Catalog, OfflineSale } from './offline';
import { cents } from '../types/pos';

export class Printer {
    readonly columns: number;
    private buffer: string;
    constructor(
        readonly width: 58 | 80 = 80,
        readonly codepage: '1252' | '850' | '858' = '1252',
    ) {
        this.columns = width === 58 ? 32 : 48;
        this.buffer = `\x1b@\x1bt${String.fromCharCode({ '1252': 16, '850': 2, '858': 19 }[codepage])}\x1bM\x00\x1ba\x00`;
    }
    raw(bytes: string) {
        this.buffer += bytes;
        return this;
    }
    align(n: number) {
        return this.raw(`\x1ba${String.fromCharCode(n)}`);
    }
    bold(enabled: boolean) {
        return this.raw(`\x1bE${enabled ? '\x01' : '\x00'}`);
    }
    large(enabled: boolean) {
        return this.raw(`\x1d!${enabled ? '\x11' : '\x00'}`);
    }
    encode(text: string) {
        const clean = text
            .replace(/\r\n?/g, '\n')
            .replace(/\t/g, ' ')
            .replace(/×/g, 'x')
            .replace(/[·—–]/g, '-')
            .split('')
            .filter((char) => {
                const code = char.charCodeAt(0);
                return (
                    code === 10 || (code >= 32 && (code < 127 || code > 159))
                );
            })
            .join('');
        return Array.from(clean, (char) => {
            if (char.charCodeAt(0) < 128) return char;
            const index = codepages[this.codepage].indexOf(char);
            return index < 0 ? '?' : String.fromCharCode(index + 128);
        }).join('');
    }
    private wrap(text: string, width: number): string[] {
        return text.split('\n').flatMap((line) => {
            const rows = [];
            while (line.length > width) {
                const space = line.lastIndexOf(' ', width);
                const split = space > 0 ? space : width;
                rows.push(line.slice(0, split));
                line = line.slice(split + (space > 0 ? 1 : 0));
            }
            return [...rows, line];
        });
    }
    line(text = '', large = false) {
        return this.raw(
            this.wrap(
                this.encode(text),
                large ? this.columns / 2 : this.columns,
            ).join('\n') + '\n',
        );
    }
    pair(label: string, value: string) {
        const right = this.encode(value).replace(/\n/g, ' ');
        const rows = this.wrap(
            this.encode(label).replace(/\n/g, ' '),
            Math.max(1, this.columns - right.length - 1),
        );
        const last = rows.pop() ?? '';
        return this.raw(
            [
                ...rows,
                last +
                    ' '.repeat(
                        Math.max(1, this.columns - last.length - right.length),
                    ) +
                    right,
            ].join('\n') + '\n',
        );
    }
    separator() {
        return this.raw('-'.repeat(this.columns) + '\n');
    }
    raster(
        width: number,
        height: number,
        dark: (x: number, y: number) => boolean,
    ) {
        const bytes = Math.ceil(width / 8);
        this.raw(
            `\x1dv0\x00${String.fromCharCode(bytes & 255, bytes >> 8, height & 255, height >> 8)}`,
        );
        for (let y = 0; y < height; y++) {
            for (let block = 0; block < bytes; block++) {
                let byte = 0;
                for (let bit = 0; bit < 8; bit++)
                    if (block * 8 + bit < width && dark(block * 8 + bit, y))
                        byte |= 1 << (7 - bit);
                this.raw(String.fromCharCode(byte));
            }
        }
        return this.raw('\n');
    }
    qr(url: string) {
        const qr = qrcode(0, 'M');
        qr.addData(url, 'Byte');
        qr.make();
        const count = qr.getModuleCount() + 8;
        const scale = Math.max(1, Math.floor(288 / count));
        return this.raster(count * scale, count * scale, (x, y) => {
            const col = Math.floor(x / scale) - 4,
                row = Math.floor(y / scale) - 4;
            return (
                row >= 0 &&
                col >= 0 &&
                row < count - 8 &&
                col < count - 8 &&
                qr.isDark(row, col)
            );
        });
    }
    finish(drawer = false) {
        return (
            this.buffer +
            '\n\n\n\x1dVB\x00' +
            (drawer ? '\x1bp\x00\x19\xfa' : '')
        );
    }
}
const labels: Record<string, string> = {
    cash: 'Efectivo',
    debit: 'Tarjeta de débito',
    credit: 'Tarjeta de crédito',
    transfer: 'Transferencia',
    other: 'Otro',
};
const money = (value: number) =>
    '$' +
    (value / 100).toLocaleString('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
export function renderOfflineTicket(
    sale: OfflineSale,
    settings: Catalog['ticket'],
    width: 58 | 80 = settings.width,
    drawer = true,
) {
    const p = new Printer(width, settings.codepage);
    p.align(1);
    const logo = settings.logos[width === 58 ? '384' : '576'];
    if (logo) p.raw(atob(logo));
    p.bold(true).line(settings.business_name).bold(false);
    for (const value of [
        settings.legal_name,
        settings.rfc,
        settings.address,
        settings.phone,
    ])
        if (value) p.line(value);
    p.align(0)
        .separator()
        .bold(true)
        .line('Folio provisional ' + sale.offline_ref)
        .bold(false)
        .line(new Date(sale.offline_at).toLocaleString('es-MX'))
        .line('Vendedor: ' + sale.seller)
        .line('Cliente: Público en general')
        .separator();
    const gross = sale.items.reduce(
        (sum, item) => sum + cents(item.unit_price) * item.quantity,
        0,
    );
    const discount = cents(sale.discount);
    let running = 0,
        allocated = 0,
        baseSum = 0;
    for (const item of sale.items) {
        const grossLine = cents(item.unit_price) * item.quantity;
        running += grossLine;
        const next = gross ? Math.round((discount * running) / gross) : 0;
        const total = grossLine - next + allocated;
        allocated = next;
        baseSum += Math.round(total / 1.16);
        p.bold(true)
            .line(item.description)
            .bold(false)
            .pair(
                `${item.quantity} x ${money(cents(item.unit_price))}`,
                money(total),
            );
        const details = [item.sku, item.brand, item.model]
            .filter(Boolean)
            .join(' - ');
        if (details) p.line(details);
        if (item.warranty) p.line('Garantía: ' + item.warranty);
        for (const serial of item.serials)
            if (serial) p.line('Serie: ' + serial);
        p.line();
    }
    const total = gross - discount;
    p.separator();
    if (discount) p.pair('Descuento incluido', money(discount));
    p.pair('Subtotal', money(baseSum))
        .pair('IVA (16 %)', money(total - baseSum))
        .bold(true)
        .line('TOTAL')
        .large(true)
        .line(money(total), true)
        .large(false)
        .bold(false)
        .line('Pesos mexicanos - Precios con IVA')
        .separator()
        .line('Pagos');
    for (const payment of sale.payments) {
        p.pair(labels[payment.method], money(cents(payment.amount)));
        if (payment.reference) p.line('Referencia: ' + payment.reference);
        if (payment.method === 'cash')
            p.pair('Efectivo recibido', money(cents(payment.received))).pair(
                'Cambio',
                money(cents(payment.received) - cents(payment.amount)),
            );
    }
    p.align(1)
        .qr(`${settings.public_url}/${sale.public_token}`)
        .line('Consulta tu compra y garantía en línea')
        .line(
            'Venta registrada sin conexión: tu folio y garantía aparecen en el QR cuando se suba',
        )
        .separator()
        .line(settings.footer);
    return btoa(
        p.finish(
            drawer &&
                settings.drawer &&
                sale.payments.some(
                    (payment) =>
                        payment.method === 'cash' && cents(payment.amount) > 0,
                ),
        ),
    );
}
