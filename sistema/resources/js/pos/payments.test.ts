import { describe, expect, it } from 'vitest';
import {
    cashSuggestions,
    createPayment,
    paymentBalance,
    paymentShare,
    synchronizePayments,
} from './payments';

describe('pagos del punto de venta', () => {
    it('aplica el total y devuelve el cambio del caso reportado', () => {
        const payments = synchronizePayments(1727017, [
            { ...createPayment(), received: 20000 },
        ]);
        expect(payments[0].amount).toBe(17270.17);
        expect(paymentBalance(1727017, payments)).toMatchObject({
            pending: 0,
            change: 272983,
            rows: [{ shortage: 0, change: 272983 }],
        });
    });
    it('recibe el pago exacto sin cambio', () => {
        const payments = synchronizePayments(1727017, [
            { ...createPayment(), received: 17270.17 },
        ]);
        expect(paymentBalance(1727017, payments)).toMatchObject({
            pending: 0,
            change: 0,
        });
    });
    it('distribuye un mixto y da cambio solo en efectivo', () => {
        const payments = synchronizePayments(1727017, [
            { ...createPayment(), received: 10000 },
            {
                ...createPayment('debit'),
                automatic: false,
                amount: 8000,
                received: 99999,
            },
        ]);
        expect(payments.map((p) => p.amount)).toEqual([9270.17, 8000]);
        expect(paymentBalance(1727017, payments)).toMatchObject({
            pending: 0,
            change: 72983,
            rows: [{ change: 72983 }, { change: 0, shortage: 0 }],
        });
    });
    it('limita el aplicado automático al recibido insuficiente y deja el saldo para otro pago', () => {
        const payments = synchronizePayments(1727017, [
            { ...createPayment(), received: 10000 },
        ]);
        expect(payments[0].amount).toBe(10000);
        expect(paymentBalance(1727017, payments)).toMatchObject({
            pending: 727017,
            change: 0,
        });
        const mixed = synchronizePayments(1727017, [
            ...payments,
            createPayment('debit'),
        ]);
        expect(mixed[1].amount).toBe(7270.17);
        expect(paymentBalance(1727017, mixed).pending).toBe(0);
    });
    it('detecta efectivo faltante en un importe manual', () => {
        const payments = synchronizePayments(1727017, [
            {
                ...createPayment(),
                automatic: false,
                amount: 17270.17,
                received: 10000,
            },
        ]);
        expect(paymentBalance(1727017, payments)).toMatchObject({
            pending: 0,
            change: 0,
            rows: [{ shortage: 727017 }],
        });
    });
    it('sincroniza carrito y descuento hasta la edición manual', () => {
        let payments = synchronizePayments(1727017, [createPayment()]);
        expect(payments[0].amount).toBe(17270.17);
        payments = synchronizePayments(1800000, payments);
        expect(payments[0].amount).toBe(18000);
        payments = synchronizePayments(1700000, payments);
        expect(payments[0].amount).toBe(17000);
        payments[0] = { ...payments[0], automatic: false, amount: 16000 };
        expect(synchronizePayments(1900000, payments)[0].amount).toBe(16000);
        expect(paymentShare(1900000, payments, 0)).toBe(1900000);
    });
    it('no muestra cambio con aplicado vacío o cero ni con recibido vacío', () => {
        for (const amount of ['', 0]) {
            expect(
                paymentBalance(100, [
                    { ...createPayment(), amount, received: 20000 },
                ]).change,
            ).toBe(0);
        }
        expect(
            paymentBalance(100, synchronizePayments(100, [createPayment()])),
        ).toMatchObject({ change: 0, rows: [{ shortage: 100 }] });
    });
    it('identifica efectivo recibido sin importe para impedir un cambio contra cero', () => {
        const payments = [
            {
                ...createPayment(),
                automatic: false,
                amount: 0,
                received: 20000,
            },
            { ...createPayment('debit'), amount: 17270.17 },
        ];
        expect(paymentBalance(1727017, payments)).toMatchObject({
            pending: 0,
            change: 0,
            rows: [{ unappliedCash: true }, { unappliedCash: false }],
        });
    });
    it('sugiere múltiplos superiores sin repetir', () => {
        expect(cashSuggestions(1727017)).toEqual([1730000, 1750000, 1800000]);
        expect(cashSuggestions(1999999)).toEqual([2000000]);
        expect(cashSuggestions(2000000)).toEqual([2010000, 2050000, 2100000]);
    });
});
