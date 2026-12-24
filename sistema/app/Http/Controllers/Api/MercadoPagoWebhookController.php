<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Checkout\QuoteCheckout;
use App\Services\Payments\MercadoPago;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Avisos de Mercado Pago: se consulta el pago a su API (no se confía en el aviso) y se aplica a la cotización. */
class MercadoPagoWebhookController extends Controller
{
    public function __invoke(Request $request, MercadoPago $mercadoPago, QuoteCheckout $checkout)
    {
        $type = $request->input('type', $request->query('topic'));
        $id = (string) ($request->query('data_id') ?? $request->query('data.id') ?? $request->input('data.id') ?? $request->query('id') ?? '');
        if ($type !== 'payment' || ! preg_match('/^\d{1,32}$/', $id)) {
            return response()->json(['ignored' => true]);
        }
        if (! $mercadoPago->enabled()) {
            return response()->noContent(503);
        }
        if (! $mercadoPago->validSignature($request, $id)) {
            return response()->json(['message' => 'Firma inválida.'], 401);
        }

        try {
            $result = $mercadoPago->payment($id);
            if ((string) ($result['id'] ?? '') !== $id) {
                return response()->json(['message' => 'Pago no coincide.'], 422);
            }
            $checkout->record($result);

            return response()->json(['received' => true]);
        } catch (Throwable $e) {
            Log::error('Mercado Pago: no se pudo conciliar el aviso', ['payment' => $id, 'error' => $e->getMessage()]);

            return response()->noContent(502); // Mercado Pago reintenta
        }
    }
}
