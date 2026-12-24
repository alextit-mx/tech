<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Services\Checkout\QuoteCheckout;
use App\Services\Shipping\Envia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Página pública de la cotización: elegir envío (o recoger en tienda) y pagar con Mercado Pago. */
class QuoteCheckoutController extends Controller
{
    public function __construct(private QuoteCheckout $checkout) {}

    public function postalCode(string $token, string $cp, Envia $envia): JsonResponse
    {
        $this->quote($token);
        $data = $envia->postalCode($cp);

        return $data ? response()->json($data) : response()->json(['message' => 'No encontramos ese código postal. Revísalo.'], 404);
    }

    public function rates(Request $request, string $token, Envia $envia): JsonResponse
    {
        $quote = $this->quote($token);
        $address = $this->address($request, $envia);
        $options = $this->checkout->rates($quote->load('items.product'), $address);
        if (! $options) {
            return response()->json(['message' => 'No pudimos cotizar el envío a ese código postal. Intenta de nuevo o elige recoger en tienda.'], 422);
        }
        // Las opciones se guardan aquí: al elegir, el precio sale del servidor, no del navegador.
        Cache::put($this->key($quote), ['address' => $address, 'options' => $options], now()->addMinutes(30));

        return response()->json(['options' => $options]);
    }

    public function choose(Request $request, string $token): RedirectResponse
    {
        $quote = $this->quote($token);
        $data = $request->validate(['mode' => ['required', 'in:pickup,ship'], 'option' => ['required_if:mode,ship', 'nullable', 'string', 'max:20']],
            ['option.required_if' => 'Elige una opción de envío.']);

        if ($data['mode'] === 'pickup') {
            $this->checkout->applyShipping($quote, null);

            return redirect()->to(route('quotes.public', $token).'#pago')->with('checkout', 'Listo: recoges tu pedido en tienda, sin costo de envío.');
        }
        $cached = Cache::get($this->key($quote));
        $option = collect($cached['options'] ?? [])->firstWhere('id', $data['option']);
        if (! $option) {
            return redirect()->to(route('quotes.public', $token).'#envio')->withErrors(['option' => 'La cotización del envío expiró. Vuelve a cotizarlo.']);
        }
        $this->checkout->applyShipping($quote, $option, $cached['address']);

        return redirect()->to(route('quotes.public', $token).'#pago')->with('checkout', 'Envío agregado a tu pedido.');
    }

    public function pay(string $token): RedirectResponse
    {
        $quote = $this->quote($token)->load('items', 'customer');
        if ($reason = $this->checkout->blocker($quote)) {
            return redirect()->to(route('quotes.public', $token).'#pago')->withErrors(['pay' => $reason]);
        }
        try {
            return redirect()->away($this->checkout->startPayment($quote));
        } catch (Throwable $e) {
            Log::error('Mercado Pago: no se pudo crear el pago', ['quote' => $quote->folio, 'error' => $e->getMessage()]);

            return redirect()->to(route('quotes.public', $token).'#pago')
                ->withErrors(['pay' => 'Mercado Pago no respondió. Intenta de nuevo en un momento.']);
        }
    }

    private function quote(string $token): Quote
    {
        return Quote::where('public_token', $token)->firstOrFail();
    }

    private function key(Quote $quote): string
    {
        return "checkout:{$quote->id}:shipping";
    }

    /** Dirección validada; estado y ciudad salen del código postal (no del navegador). */
    private function address(Request $request, Envia $envia): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'regex:/^\d{10}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'postal_code' => ['required', 'regex:/^\d{5}$/'],
            'district' => ['required', 'string', 'max:120'],
            'street' => ['required', 'string', 'max:150'],
            'number' => ['required', 'string', 'max:30'],
            'reference' => ['nullable', 'string', 'max:200'],
        ], [
            'name.required' => 'Escribe quién recibe.',
            'phone.required' => 'Escribe un teléfono para la paquetería.',
            'phone.regex' => 'El teléfono debe tener 10 dígitos.',
            'postal_code.required' => 'Escribe el código postal.',
            'postal_code.regex' => 'El código postal tiene 5 dígitos.',
            'district.required' => 'Elige la colonia.',
            'street.required' => 'Escribe la calle.',
            'number.required' => 'Escribe el número.',
        ]);
        $place = $envia->postalCode($data['postal_code']);
        abort_unless($place, 422, 'No encontramos ese código postal. Revísalo.');

        return $data + ['state' => $place['state'], 'city' => $place['city']];
    }
}
