<?php

namespace App\Http\Controllers;

use App\Models\Quote;
use App\Services\Checkout\QuoteCheckout;
use App\Services\Payments\MercadoPago;
use App\Support\QuotePdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PublicQuoteController extends Controller
{
    public function show(Request $request, string $token, QuoteCheckout $checkout, MercadoPago $mercadoPago): View
    {
        $quote = Quote::with('items', 'customer')->where('public_token', $token)->firstOrFail();

        // Al volver de Mercado Pago (trae payment_id): se confirma ya, sin esperar el aviso.
        $paymentId = (string) $request->query('payment_id', '');
        if (preg_match('/^\d{1,32}$/', $paymentId) && $mercadoPago->enabled() && $quote->payment_status !== 'paid') {
            try {
                $result = $mercadoPago->payment($paymentId);
                if ($quote->payments()->where('reference', (string) ($result['external_reference'] ?? ''))->exists()) {
                    $checkout->record($result);
                    $quote->refresh()->load('items', 'customer');
                }
            } catch (Throwable $e) {
                Log::warning('Mercado Pago: no se pudo confirmar al regresar', ['quote' => $quote->folio, 'error' => $e->getMessage()]);
            }
        }

        return view('site.quote', [
            'quote' => $quote,
            'blocker' => $checkout->blocker($quote),
            'canPayOnline' => $mercadoPago->enabled(),
            'shippingEnabled' => $checkout->shippingEnabled(),
            'returned' => $request->query('pago'),
        ]);
    }

    public function pdf(string $token): Response
    {
        return QuotePdf::download(Quote::where('public_token', $token)->firstOrFail());
    }

    public function pdfAnnex(string $token): Response
    {
        return QuotePdf::withAnnex(Quote::where('public_token', $token)->firstOrFail());
    }
}
