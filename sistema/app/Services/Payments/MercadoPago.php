<?php

namespace App\Services\Payments;

use App\Models\Quote;
use App\Models\QuotePayment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Mercado Pago Checkout Pro: el cliente paga en la página de Mercado Pago (tarjeta, meses, OXXO, SPEI, saldo);
 * aquí nunca pasan datos de tarjeta. El resultado se confirma consultando el pago a la API de Mercado Pago.
 */
class MercadoPago
{
    public function enabled(): bool
    {
        return filled(config('services.mercadopago.access_token'));
    }

    /** Crea la preferencia de pago y devuelve [id, url de pago]. */
    public function createPreference(Quote $quote, QuotePayment $payment): array
    {
        $back = route('quotes.public', $quote->public_token);
        $data = $this->client()->withHeader('X-Idempotency-Key', $payment->reference)->post('/checkout/preferences', [
            'items' => [[
                'id' => $quote->folio,
                'title' => "Pedido {$quote->folio} · Tech Computer",
                'description' => 'Equipo de cómputo y accesorios'.($quote->shipping && ($quote->shipping['mode'] ?? null) === 'ship' ? ' con envío' : ''),
                'quantity' => 1,
                'currency_id' => 'MXN',
                'unit_price' => (float) $payment->amount,
            ]],
            'payer' => array_filter(['name' => $quote->customer?->name, 'email' => $quote->customer?->email]),
            'external_reference' => $payment->reference,
            'back_urls' => ['success' => $back.'?pago=listo', 'pending' => $back.'?pago=pendiente', 'failure' => $back.'?pago=error'],
            'auto_return' => 'approved',
            'notification_url' => url('/api/webhooks/mercadopago'),
            'statement_descriptor' => 'TECHCOMPUTER',
            'expires' => true,
            'expiration_date_to' => now()->addDay()->toIso8601String(),
        ])->throw()->json();

        return [(string) $data['id'], (string) $data['init_point']];
    }

    public function payment(string $id): array
    {
        return $this->client()->get('/v1/payments/'.$id)->throw()->json();
    }

    /**
     * Firma del aviso (x-signature) con la clave secreta de Webhooks. Si no hay clave configurada se acepta: de todos
     * modos el pago se consulta directo a Mercado Pago con nuestro token, nunca se confía en el contenido del aviso.
     */
    public function validSignature(Request $request, string $id): bool
    {
        $secret = (string) config('services.mercadopago.webhook_secret');
        if ($secret === '') {
            return true;
        }
        $fields = [];
        foreach (explode(',', (string) $request->header('x-signature')) as $field) {
            $pair = explode('=', trim($field), 2);
            if (count($pair) === 2) {
                $fields[trim($pair[0])] = trim($pair[1]);
            }
        }
        $ts = $fields['ts'] ?? '';
        $v1 = $fields['v1'] ?? '';
        if (! ctype_digit($ts) || ! preg_match('/^[a-f0-9]{64}$/', $v1)) {
            return false;
        }
        $requestId = $request->header('x-request-id');
        $manifest = 'id:'.strtolower($id).';'.($requestId ? 'request-id:'.$requestId.';' : '').'ts:'.$ts.';';

        return hash_equals(hash_hmac('sha256', $manifest, $secret), $v1);
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl('https://api.mercadopago.com')->acceptJson()
            ->withToken((string) config('services.mercadopago.access_token'))
            ->connectTimeout(5)->timeout(15);
    }
}
