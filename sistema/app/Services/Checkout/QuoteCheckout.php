<?php

namespace App\Services\Checkout;

use App\Models\Quote;
use App\Models\QuotePayment;
use App\Services\Payments\MercadoPago;
use App\Services\Shipping\Envia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Venta en línea sobre una cotización: el cliente elige envío (Envia.com) o recoger en tienda, y paga con Mercado Pago.
 * El envío es una partida más (SKU ENVIO). Al aprobarse el pago la cotización queda «Aceptada» y «Pagada en línea».
 */
class QuoteCheckout
{
    public function __construct(private MercadoPago $mercadoPago, private Envia $envia) {}

    /** Null si se puede pagar en línea; si no, el motivo para el cliente. */
    public function blocker(Quote $quote): ?string
    {
        return match (true) {
            ! $this->mercadoPago->enabled() => 'El pago en línea no está disponible por ahora. Escríbenos por WhatsApp y te ayudamos.',
            $quote->payment_status === 'paid' => 'Esta cotización ya está pagada.',
            in_array($quote->status, ['rejected', 'cancelled'], true) => 'Esta cotización ya no está activa. Pídenos una nueva.',
            (bool) $quote->valid_until?->endOfDay()->isPast() => 'La vigencia de esta cotización terminó y los precios pudieron cambiar sin previo aviso. Pídenos una actualizada.',
            (bool) $quote->has_pending_prices => 'Hay productos con precio por confirmar. Te lo pasamos por WhatsApp antes de cobrar.',
            (float) $quote->total <= 0 => 'La cotización no tiene importe para cobrar.',
            empty($quote->shipping) => 'Elige si recoges en tienda o te lo enviamos.',
            default => null,
        };
    }

    public function shippingEnabled(): bool
    {
        return $this->envia->enabled();
    }

    /** Valor de los productos (sin la partida de envío), con IVA. */
    public function goodsTotal(Quote $quote): float
    {
        return round((float) $quote->items->where('sku', '!=', Quote::SHIPPING_SKU)->sum('line_total') - (float) $quote->discount, 2);
    }

    public function weightKg(Quote $quote): float
    {
        $default = (float) config('services.envia.default_weight_kg', 1.5);
        $quote->loadMissing('items.product');

        return $quote->items->where('sku', '!=', Quote::SHIPPING_SKU)
            ->sum(fn ($item) => $item->quantity * ((float) ($item->product?->weight_kg ?? 0) ?: $default));
    }

    public function rates(Quote $quote, array $address): array
    {
        $options = $this->envia->rates($address, $this->weightKg($quote), $this->goodsTotal($quote));
        $free = config('services.envia.free_from');

        return $free !== null && $this->goodsTotal($quote) >= (float) $free
            ? array_map(fn ($option) => ['price' => 0.0, 'free' => true] + $option, $options)
            : $options;
    }

    /** Pone (o cambia) el envío: $option null = recoger en tienda. Recalcula el total. */
    public function applyShipping(Quote $quote, ?array $option, ?array $address = null): Quote
    {
        return DB::transaction(function () use ($quote, $option, $address) {
            $quote = Quote::lockForUpdate()->findOrFail($quote->id);
            abort_if($quote->payment_status === 'paid', 409, 'Esta cotización ya está pagada.');
            $quote->items()->where('sku', Quote::SHIPPING_SKU)->delete();

            if ($option) {
                $price = round((float) $option['price'], 2);
                $quote->items()->create([
                    'sku' => Quote::SHIPPING_SKU, 'brand' => $option['carrier_name'],
                    'description' => trim("Envío {$option['carrier_name']} · {$option['description']}".($option['days'] ? " ({$option['days']})" : '')),
                    'quantity' => 1, 'unit_price' => $price, 'unit_cost' => null, 'line_total' => $price,
                    'sort' => (int) $quote->items()->max('sort') + 1,
                ]);
                $quote->shipping = ['mode' => 'ship'] + array_intersect_key($option, array_flip(['carrier', 'carrier_name', 'service', 'description', 'days', 'price']))
                    + ['address' => $address];
            } else {
                $quote->shipping = ['mode' => 'pickup'];
            }

            $sum = $quote->items()->whereNotNull('line_total')->sum('line_total');
            $quote->total = max(0, round((float) $sum - (float) $quote->discount, 2));
            $quote->save();

            return $quote->load('items', 'customer');
        });
    }

    /** Crea el intento de pago y devuelve la URL de Mercado Pago. */
    public function startPayment(Quote $quote): string
    {
        $payment = $quote->payments()->create([
            'reference' => (string) Str::uuid(), 'amount' => $quote->total, 'currency' => 'MXN', 'status' => 'created',
        ]);
        [$preference, $url] = $this->mercadoPago->createPreference($quote, $payment);
        $payment->update(['preference_id' => $preference]);

        return $url;
    }

    /** Aplica el resultado de un pago consultado a Mercado Pago. Idempotente. */
    public function record(array $result): ?QuotePayment
    {
        $reference = $result['external_reference'] ?? null;
        if (! is_string($reference) || ! Str::isUuid($reference)) {
            return null;
        }

        return DB::transaction(function () use ($reference, $result) {
            $payment = QuotePayment::where('reference', $reference)->lockForUpdate()->first();
            if (! $payment) {
                return null;
            }
            $quote = Quote::lockForUpdate()->findOrFail($payment->quote_id);
            $status = match ($result['status'] ?? null) {
                'approved' => 'approved',
                'pending', 'in_process', 'authorized' => 'pending',
                'rejected' => 'rejected',
                'cancelled' => 'cancelled',
                'refunded', 'charged_back' => 'refunded',
                default => 'pending',
            };
            // El monto pagado debe ser el que pedimos; si no, se marca para revisión y no se da por pagada.
            $amountOk = abs((float) ($result['transaction_amount'] ?? 0) - (float) $payment->amount) < 0.01
                && strtoupper((string) ($result['currency_id'] ?? 'MXN')) === 'MXN';
            if ($status === 'approved' && ! $amountOk) {
                $status = 'review';
                Log::warning('Mercado Pago: monto distinto al de la cotización', ['quote' => $quote->folio, 'payment' => $result['id'] ?? null]);
            }

            $payment->fill([
                'payment_id' => isset($result['id']) ? (string) $result['id'] : $payment->payment_id,
                'status' => $status, 'status_detail' => $result['status_detail'] ?? null,
                'payload' => array_intersect_key($result, array_flip(['id', 'status', 'status_detail', 'transaction_amount', 'currency_id',
                    'payment_method_id', 'payment_type_id', 'installments', 'date_approved', 'date_created'])),
                'paid_at' => $status === 'approved' ? ($payment->paid_at ?? now()) : $payment->paid_at,
            ])->save();

            if ($quote->payment_status !== 'paid') {
                $quote->payment_status = match ($status) {
                    'approved' => 'paid', 'pending' => 'pending', 'review' => 'review', default => 'rejected',
                };
                if ($status === 'approved') {
                    $quote->paid_at = now();
                    $quote->status = 'accepted';
                }
                $quote->save();
            }

            return $payment;
        });
    }
}
