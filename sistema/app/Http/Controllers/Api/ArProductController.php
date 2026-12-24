<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\ProductSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Productos de Tech Computer para las cotizaciones de ARsystems.
 *
 * Todo va SIN IVA y en pesos (AR suma su IVA en la cotización):
 * - price: precio de Tech sin IVA (null si el producto es «a cotizar»).
 * - cost: costo sin IVA en MXN (null si no está capturado, está en dólares o AR_API_SHARE_COST=false).
 * - markup_percent: ganancia de Tech sobre ese costo; AR la usa como sugerencia y se puede cambiar.
 */
class ArProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ], [
            'q.required' => 'Escribe qué producto buscas.',
            'q.min' => 'Escribe al menos 2 letras.',
        ]);

        $products = ProductSearch::apply(Product::query(), $data['q'])
            ->with(['brand:id,name', 'images'])
            ->limit($data['limit'] ?? 8)->get();

        return response()->json(['data' => $products->map(fn (Product $product) => $this->row($product))->values()]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }
        $product = Product::with(['brand:id,name', 'images'])->find($id);

        return $product
            ? response()->json(['data' => $this->row($product)])
            : response()->json(['message' => 'Ese producto ya no existe en Tech Computer.'], 404);
    }

    /** Sin token configurado la API no existe (404); con token incorrecto, 401. */
    private function deny(Request $request): ?JsonResponse
    {
        $token = (string) config('services.arsystems.token');
        if ($token === '') {
            return response()->json(['message' => 'La API para ARsystems está desactivada.'], 404);
        }
        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['message' => 'Token incorrecto.'], 401);
        }

        return null;
    }

    private function row(Product $product): array
    {
        $factor = 1 + (float) config('services.arsystems.tax_rate', 16) / 100;
        $price = $product->price_mode === 'show' && (float) $product->price > 0 ? round((float) $product->price / $factor, 2) : null;
        $cost = config('services.arsystems.share_cost') && $product->cost_currency !== 'USD' && (float) $product->cost > 0
            ? round((float) $product->cost, 2) : null;
        $image = $product->imageUrl();

        return [
            'id' => (string) $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'description' => Str::limit(trim(strip_tags((string) ($product->short_description ?: $product->description))), 1000, '…') ?: null,
            'brand' => $product->brand?->name,
            'model' => $product->model,
            'cost' => $cost,
            'markup_percent' => $cost !== null && $price !== null ? round(($price / $cost - 1) * 100, 2) : null,
            'price' => $price,
            'stock' => (int) $product->stock + (int) $product->stock_24h,
            'image' => $image && str_starts_with($image, 'https://') ? $image : null,
        ];
    }
}
