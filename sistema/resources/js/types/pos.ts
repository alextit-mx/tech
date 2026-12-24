import type { PickedCustomer } from '@/lib/customers';
export interface SaleLine {
    product_id: number | null;
    sku: string | null;
    brand: string | null;
    model: string | null;
    description: string;
    quantity: number;
    list_price: number | string | null;
    unit_price: number | string | null;
    warranty: string | null;
    serials: (string | null)[];
    stock?: number;
    stock_24h?: number;
    image?: string;
    current_price?: number | null;
    total?: string;
    base?: string;
    tax?: string;
}
export interface Payment {
    method: string;
    amount: number | string;
    received: number | string | null;
    reference: string;
    change?: string | null;
}
export interface SaleRecord {
    offline_ref: string | null;
    offline_at: string | null;
    id: number;
    folio: string;
    customer: PickedCustomer;
    user: { id: number; name: string };
    status: 'completed' | 'cancelled';
    invoice_status: string;
    subtotal: string;
    tax: string;
    discount: string;
    total: string;
    created_at: string;
    cancelled_at: string | null;
    cancel_reason: string | null;
    notes: string | null;
    items: SaleLine[];
    payments: Payment[];
    quote: { id: number; folio: string } | null;
    warranty: {
        id: number;
        folio: string;
        status: string;
        items: {
            id: number;
            description: string;
            serial: string | null;
            months: number;
            ends_at: string;
            active: boolean;
        }[];
    } | null;
}
export interface CashSession {
    id: number;
    opening_amount: string;
    opened_at: string;
    closed_at: string | null;
    expected_amount: string | null;
    counted_amount: string | null;
    difference: string | null;
    notes: string | null;
    user?: { name: string };
    movements: {
        id: number;
        type: string;
        amount: string;
        reason: string;
        created_at: string;
        sale_id: number | null;
    }[];
}
export interface Pagination<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    prev_page_url: string | null;
    next_page_url: string | null;
    current_page: number;
    last_page: number;
    total: number;
}
export const money = (value: number | string | null | undefined) =>
    new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN',
    }).format(Number(value ?? 0));
export const cents = (value: number | string | null | undefined) =>
    Math.round(Number(value || 0) * 100);
export const dateTime = (value: string) =>
    new Date(value).toLocaleString('es-MX', {
        dateStyle: 'short',
        timeStyle: 'short',
    });
