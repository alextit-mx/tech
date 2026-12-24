import type { Payment } from '../types/pos';
import { cents } from '../types/pos';

export interface EditablePayment extends Payment {
    automatic: boolean;
}

export function createPayment(method = 'cash'): EditablePayment {
    return { method, amount: 0, received: '', reference: '', automatic: true };
}

// Reserva los importes manuales antes de distribuir el saldo entre pagos automáticos.
export function synchronizePayments(
    total: number,
    payments: EditablePayment[],
) {
    let remaining = Math.max(
        0,
        total -
            payments.reduce(
                (sum, p) => sum + (p.automatic ? 0 : cents(p.amount)),
                0,
            ),
    );
    return payments.map((payment) => {
        if (!payment.automatic) return { ...payment };
        const amount =
            payment.method === 'cash' &&
            payment.received !== '' &&
            payment.received !== null
                ? Math.min(remaining, Math.max(0, cents(payment.received)))
                : remaining;
        remaining -= amount;
        return { ...payment, amount: amount / 100 };
    });
}

export function paymentBalance(total: number, payments: Payment[]) {
    const rows = payments.map((payment) => {
        const amount = cents(payment.amount);
        const received = cents(payment.received);
        return {
            unappliedCash:
                payment.method === 'cash' && amount <= 0 && received > 0,
            shortage:
                payment.method === 'cash' ? Math.max(0, amount - received) : 0,
            change:
                payment.method === 'cash' && amount > 0
                    ? Math.max(0, received - amount)
                    : 0,
        };
    });
    const applied = payments.reduce((sum, p) => sum + cents(p.amount), 0);
    return {
        applied,
        pending: total - applied,
        change: rows.reduce((sum, p) => sum + p.change, 0),
        rows,
    };
}

export function paymentShare(
    total: number,
    payments: Payment[],
    index: number,
) {
    return Math.max(
        0,
        total -
            payments.reduce(
                (sum, p, i) => sum + (i === index ? 0 : cents(p.amount)),
                0,
            ),
    );
}

export function cashSuggestions(balance: number) {
    return [
        ...new Set(
            [10000, 50000, 100000].map(
                (bill) => (Math.floor(balance / bill) + 1) * bill,
            ),
        ),
    ];
}
