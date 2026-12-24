<?php

namespace App\Services;

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warranty;
use App\Support\Folio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(private CashService $cash) {}

    public static function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public function complete(array $data, User $user, bool $offline = false): Sale
    {
        return DB::transaction(function () use ($data, $user, $offline) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (! empty($data['client_uuid']) && $existing = Sale::where('client_uuid', $data['client_uuid'])->first()) {
                abort_unless($existing->user_id === $user->id, 403);
                if ($offline) {
                    $this->rememberOffline($existing, $data);
                }

                return $existing;
            }
            $session = $offline ? $this->offlineSession($data, $user) : $this->cash->current($user);
            $quote = empty($data['quote_id']) ? null : Quote::whereKey($data['quote_id'])->lockForUpdate()->firstOrFail();
            if ($quote?->sales()->exists() && empty($data['confirm_resale'])) {
                throw ValidationException::withMessages(['quote_id' => 'Esta cotización ya está vendida. Confirma si deseas venderla otra vez.']);
            }
            $products = Product::whereIn('id', collect($data['items'])->pluck('product_id')->filter())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $gross = array_map(fn ($row) => self::cents($row['unit_price']) * $row['quantity'], $data['items']);
            $sum = array_sum($gross);
            $discount = self::cents($data['discount'] ?? 0);
            if ($discount > $sum || $sum - $discount > 999999999999) {
                throw ValidationException::withMessages(['discount' => 'El descuento o el total están fuera del importe permitido.']);
            }
            $total = $sum - $discount;
            if (array_sum(array_map(fn ($p) => self::cents($p['amount']), $data['payments'])) !== $total) {
                throw ValidationException::withMessages(['payments' => 'Los importes aplicados deben cubrir exactamente el total de la venta.']);
            }
            $sale = Sale::create([
                'folio' => Folio::next('VTA'), 'customer_id' => $data['customer_id'] ?? Customer::generalPublic()->id,
                'user_id' => $user->id, 'quote_id' => $quote?->id, 'cash_session_id' => $session->id,
                'status' => 'completed', 'discount' => $discount / 100, 'total' => $total / 100,
                'subtotal' => 0, 'tax' => 0, 'public_token' => $offline ? $data['public_token'] : Str::random(40), 'notes' => $data['notes'] ?? null,
                'client_uuid' => $data['client_uuid'] ?? null,
                ...($offline ? ['offline_ref' => $data['offline_ref'], 'offline_at' => $data['offline_at'], 'created_at' => $data['offline_at']] : []),
            ]);
            $warranty = Warranty::create([
                'folio' => Folio::next('GAR'), 'sale_id' => $sale->id, 'customer_id' => $sale->customer_id,
                'user_id' => $user->id, 'quote_id' => $quote?->id, 'starts_at' => $offline ? $sale->created_at->startOfDay() : today(), 'terms' => setting('warranty_terms', ''),
            ]);
            $baseSum = 0;
            $allocated = 0;
            $running = 0;
            foreach ($data['items'] as $index => $row) {
                $product = empty($row['product_id']) ? null : $products->get($row['product_id']);
                if (! $offline && ! empty($row['product_id']) && ! $product) {
                    throw ValidationException::withMessages(["items.$index.product_id" => 'El producto ya no está disponible.']);
                }
                $serials = $row['serials'] ?? [];
                if (count($serials) > $row['quantity']) {
                    throw ValidationException::withMessages(["items.$index.serials" => 'Captura como máximo una serie por pieza.']);
                }
                // Prorrateo acumulado en centavos: el descuento completo queda distribuido sin residuos.
                $running += $gross[$index];
                $next = $sum > 0 ? (int) round($discount * $running / $sum) : 0;
                $lineTotal = $gross[$index] - ($next - $allocated);
                $allocated = $next;
                $base = (int) round($lineTotal / 1.16);
                $baseSum += $base;
                $local = $product ? min($row['quantity'], $product->stock) : 0;
                $nextDay = $product ? min($row['quantity'] - $local, $product->stock_24h) : 0;
                if ($product) {
                    $product->update(['stock' => $product->stock - $local, 'stock_24h' => $product->stock_24h - $nextDay]);
                }
                $sale->items()->create([
                    'product_id' => $product?->id, 'sku' => $product?->sku ?? ($row['sku'] ?? null),
                    'brand' => $row['brand'] ?? $product?->brand?->name, 'model' => $row['model'] ?? $product?->model,
                    'description' => $row['description'], 'quantity' => $row['quantity'],
                    'list_price' => $offline ? ($row['list_price'] ?? $product?->price) : $product?->price, 'unit_price' => $row['unit_price'],
                    'total' => $lineTotal / 100, 'base' => $base / 100, 'tax' => ($lineTotal - $base) / 100,
                    'warranty' => $row['warranty'] ?? QuoteService::warrantyText($product?->warranty_months),
                    'serials' => $serials, 'stock_taken' => $local, 'stock_24h_taken' => $nextDay,
                ]);
                $text = $row['warranty'] ?? '';
                $months = $product?->warranty_months ?: 12;
                if (preg_match('/(\d+)\s*(AÑO|MES)/iu', $text, $match)) {
                    $months = (int) $match[1] * (mb_strtoupper($match[2]) === 'AÑO' ? 12 : 1);
                }
                $months = max(1, min(60, $months));
                for ($piece = 0; $piece < $row['quantity']; $piece++) {
                    $warranty->items()->create(['description' => $row['description'], 'serial' => $serials[$piece] ?? null, 'months' => $months]);
                }
            }
            foreach ($data['payments'] as $index => $payment) {
                $amount = self::cents($payment['amount']);
                $received = $payment['method'] === 'cash' ? self::cents($payment['received'] ?? $payment['amount']) : null;
                if ($received !== null && $received < $amount) {
                    throw ValidationException::withMessages(["payments.$index.received" => 'El efectivo recibido no alcanza para el importe aplicado.']);
                }
                $sale->payments()->create([
                    'method' => $payment['method'], 'amount' => $amount / 100,
                    'received' => $received === null ? null : $received / 100,
                    'change' => $received === null ? null : ($received - $amount) / 100,
                    'reference' => $payment['reference'] ?? null,
                ]);
            }
            $sale->update(['subtotal' => $baseSum / 100, 'tax' => ($total - $baseSum) / 100]);
            $quote?->update(['status' => 'accepted']);
            if ($offline && $session->closed_at) {
                $sale->update(['notes' => trim(($sale->notes ?? '')."\nRegistrada sin conexión; se conservó la caja cerrada #{$session->id}.")]);
            }

            return $sale;
        }, 3);
    }

    private function offlineSession(array $data, User $user): CashSession
    {
        $original = CashSession::whereKey($data['cash_session_id'])->where('user_id', $user->id)->lockForUpdate()->firstOrFail();

        return $original->closed_at
            ? (CashSession::where('user_id', $user->id)->whereNull('closed_at')->lockForUpdate()->first() ?? $original)
            : $original;
    }

    private function rememberOffline(Sale $sale, array $data): void
    {
        if ($sale->offline_ref && $sale->offline_ref !== $data['offline_ref']) {
            throw ValidationException::withMessages(['offline_ref' => 'El UUID ya tiene otro folio provisional.']);
        }
        if ($sale->public_token !== $data['public_token']) {
            $alias = DB::table('sale_token_aliases')->where('token', $data['public_token'])->first();
            if ($alias && $alias->sale_id !== $sale->id) {
                throw ValidationException::withMessages(['public_token' => 'El token pertenece a otra venta.']);
            }
            DB::table('sale_token_aliases')->updateOrInsert(['token' => $data['public_token']], ['sale_id' => $sale->id]);
        }
        $sale->update(['offline_ref' => $data['offline_ref'], 'offline_at' => $data['offline_at']]);
    }

    public function cancel(Sale $sale, User $user, string $reason): void
    {
        Gate::forUser($user)->authorize('cancel-sales');
        DB::transaction(function () use ($sale, $user, $reason) {
            // Todas las operaciones de caja toman primero el bloqueo del usuario.
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->status !== 'completed' || $sale->invoice_status === 'invoiced') {
                throw ValidationException::withMessages(['cancel_reason' => 'La venta ya está cancelada o tiene una factura timbrada.']);
            }
            $cash = self::cents($sale->payments()->where('method', 'cash')->sum('amount'));
            if ($cash > 0) {
                $this->cash->current($user)->movements()->create([
                    'user_id' => $user->id, 'type' => 'refund', 'amount' => $cash / 100,
                    'reason' => $reason, 'sale_id' => $sale->id,
                ]);
            }
            foreach ($sale->items()->orderBy('product_id')->get() as $item) {
                $product = Product::withTrashed()->whereKey($item->product_id)->lockForUpdate()->first();
                if ($product) {
                    $product->update(['stock' => $product->stock + $item->stock_taken, 'stock_24h' => $product->stock_24h + $item->stock_24h_taken]);
                }
            }
            $sale->warranty()->update(['voided_at' => now(), 'void_reason' => $reason]);
            $sale->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancel_reason' => $reason]);
        }, 3);
    }
}
