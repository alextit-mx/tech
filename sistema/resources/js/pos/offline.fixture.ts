import type { Catalog, OfflineSale } from './offline';
import { offlineRef, randomToken, saleUuid } from './offline';
export const catalog: Catalog = {
    generated_at: '2026-11-11T10:00:00-06:00',
    customer: { id: 1, name: 'Público en general', phone: null },
    products: [
        {
            product_id: 1,
            sku: 'RAM-16',
            gtin: '7501234567890',
            brand: 'Kingston',
            model: 'Fury',
            description: 'Memoria DDR5',
            quantity: 1,
            list_price: 116,
            unit_price: 116,
            warranty: '24 MESES',
            serials: [],
            stock: 2,
            stock_24h: 0,
        },
        {
            product_id: 2,
            sku: 'RAM-160',
            gtin: null,
            brand: 'Kingston',
            model: 'Value',
            description: 'Memoria DDR4',
            quantity: 1,
            list_price: 100,
            unit_price: 100,
            warranty: '12 MESES',
            serials: [],
        },
    ],
    ticket: {
        width: 80,
        codepage: '1252',
        business_name: 'Tech Computer',
        legal_name: '',
        rfc: '',
        address: '',
        phone: '',
        footer: '¡Gracias por tu compra!',
        drawer: true,
        auto_print: true,
        public_url: 'https://techcomputer.com.mx/venta',
        logos: {},
    },
};
export function draft(): OfflineSale {
    return {
        client_uuid: saleUuid(),
        user_id: 1,
        seller: 'Vendedor',
        public_token: randomToken(),
        offline_ref: offlineRef(),
        offline_at: new Date().toISOString(),
        cash_session_id: 1,
        items: [catalog.products[0]],
        payments: [
            { method: 'cash', amount: 116, received: 200, reference: '' },
        ],
        discount: 0,
        notes: '',
        state: 'pendiente',
    };
}
