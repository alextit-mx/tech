<?php

namespace App\Services\Shipping;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envia.com: cotiza el envío con varias paqueterías a la vez (una petición por paquetería, en paralelo) y completa
 * estado, ciudad y colonias a partir del código postal (servicio público, sin token).
 * Docs: https://docs.envia.com (POST /ship/rate/, GET geocodes.envia.com/zipcode/MX/{cp}).
 */
class Envia
{
    public function enabled(): bool
    {
        $origin = config('services.envia.origin');

        return filled(config('services.envia.token')) && filled($origin['postal_code'] ?? null) && filled($origin['state'] ?? null);
    }

    /** Datos del código postal: estado (nombre y código de 2 letras), ciudad y colonias. Null si no existe. */
    public function postalCode(string $cp): ?array
    {
        if (! preg_match('/^\d{5}$/', $cp)) {
            return null;
        }

        return Cache::remember("envia:cp:$cp", now()->addDays(7), function () use ($cp) {
            try {
                $row = Http::acceptJson()->timeout(6)->get("https://geocodes.envia.com/zipcode/MX/$cp")->throw()->json('0');
            } catch (Throwable $e) {
                Log::warning('Envia: no se pudo consultar el código postal', ['cp' => $cp, 'error' => $e->getMessage()]);

                return null;
            }
            $state = $row['state']['code']['2digit'] ?? null;

            return $state ? [
                'postal_code' => $cp,
                'state' => $state,
                'state_name' => $row['state']['name'] ?? $state,
                'city' => $row['locality'] ?? ($row['regions']['region_2'] ?? ''),
                'suburbs' => array_values(array_filter((array) ($row['suburbs'] ?? []), 'is_string')),
            ] : null;
        });
    }

    /**
     * Opciones de envío ordenadas por precio (con IVA, en MXN).
     *
     * @param  array  $destination  name, phone, email, street, number, district, city, state (2 letras), postal_code
     * @return list<array{id:string, carrier:string, carrier_name:string, service:string, description:string, days:?string, price:float}>
     */
    public function rates(array $destination, float $weightKg, float $declaredValue): array
    {
        if (! $this->enabled()) {
            return [];
        }
        $origin = config('services.envia.origin');
        $box = config('services.envia.box');
        $body = fn (string $carrier) => [
            'origin' => $this->address($origin),
            'destination' => $this->address($destination),
            'packages' => [[
                'type' => 'box', 'content' => 'Equipo de cómputo', 'amount' => 1, 'name' => 'Pedido Tech Computer',
                'declaredValue' => round($declaredValue, 2), 'lengthUnit' => 'CM', 'weightUnit' => 'KG',
                'weight' => max(0.1, round($weightKg, 2)),
                'dimensions' => ['length' => $box['length'], 'width' => $box['width'], 'height' => $box['height']],
            ]],
            'settings' => ['currency' => 'MXN'],
            'shipment' => ['type' => 1, 'carrier' => $carrier],
        ];
        $base = config('services.envia.sandbox') ? 'https://api-test.envia.com' : 'https://api.envia.com';
        $carriers = config('services.envia.carriers');

        try {
            $responses = Http::pool(fn (Pool $pool) => array_map(fn ($carrier) => $pool->as($carrier)
                ->baseUrl($base)->withToken((string) config('services.envia.token'))->acceptJson()
                ->connectTimeout(4)->timeout(10)->post('/ship/rate/', $body($carrier)), $carriers));
        } catch (Throwable $e) {
            Log::warning('Envia: no se pudo cotizar', ['error' => $e->getMessage()]);

            return [];
        }

        $fee = (float) config('services.envia.handling_fee', 0);
        $options = [];
        foreach ($responses as $carrier => $response) {
            if (! $response instanceof Response || ! $response->successful() || ($response->json('meta') === 'error')) {
                continue;
            }
            foreach ((array) $response->json('data') as $rate) {
                $price = is_numeric($rate['totalPrice'] ?? null) ? (float) $rate['totalPrice'] : null;
                if ($price === null || $price <= 0 || strtoupper((string) ($rate['currency'] ?? 'MXN')) !== 'MXN') {
                    continue;
                }
                $service = (string) ($rate['service'] ?? '');
                $options[] = [
                    'id' => substr(sha1($carrier.'|'.$service.'|'.$price), 0, 12),
                    'carrier' => (string) ($rate['carrier'] ?? $carrier),
                    'carrier_name' => (string) ($rate['carrierDescription'] ?? ucfirst($carrier)),
                    'service' => $service,
                    'description' => (string) ($rate['serviceDescription'] ?? $service),
                    'days' => $rate['deliveryEstimate'] ?? null,
                    'price' => round($price + $fee, 2),
                ];
            }
        }
        usort($options, fn ($a, $b) => $a['price'] <=> $b['price']);

        return array_slice($options, 0, max(1, (int) config('services.envia.max_options', 6)));
    }

    private function address(array $data): array
    {
        return array_filter([
            'name' => $data['name'] ?? null, 'company' => $data['company'] ?? null, 'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null, 'phone_code' => 'MX', 'street' => $data['street'] ?? null,
            'number' => $data['number'] ?? null, 'district' => $data['district'] ?? null, 'city' => $data['city'] ?? null,
            'state' => $data['state'] ?? null, 'country' => 'MX', 'postalCode' => $data['postal_code'] ?? null,
            'reference' => $data['reference'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
    }
}
