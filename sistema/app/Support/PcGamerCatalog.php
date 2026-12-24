<?php

namespace App\Support;

use App\Models\Build;
use App\Models\Product;
use Illuminate\Support\Collection;

class PcGamerCatalog
{
    public static function items(): Collection
    {
        $builds = Build::live()->whereIn('use', ['gaming1080', 'gaming1440', 'gaming4k', 'stream'])
            ->with('products.images')->limit(8)->get()->map(function (Build $build) {
                [$level, $label] = $build->availability();

                return [
                    'kind' => 'build',
                    'name' => $build->name, 'url' => Seo::url(route('shop.build', $build, false)),
                    'image' => $build->imageUrl() ?? $build->products->first(fn ($p) => $p->imageUrl())?->imageUrl(),
                    'price' => $build->total(), 'level' => $level, 'availability' => $label,
                    'highlights' => $build->highlights(),
                    'updated_at' => $build->products->pluck('updated_at')->push($build->updated_at)->max(),
                ];
            });
        $products = Product::publiclyVisible()->whereHas('category', fn ($q) => $q->where('slug', 'pcs-armadas')
            ->orWhereHas('parent', fn ($p) => $p->where('slug', 'pcs-armadas')))
            ->with('images')->orderByDesc('is_featured')->orderBy('id')->limit(8 - $builds->count())->get()
            ->map(fn (Product $product) => [
                'kind' => 'product',
                'name' => $product->name, 'url' => Seo::url(route('shop.product', $product, false)),
                'image' => $product->imageUrl(), 'price' => $product->publicPrice(),
                'level' => $product->stockLevel(), 'availability' => $product->stockLabel(),
                'highlights' => self::productHighlights($product), 'updated_at' => $product->updated_at,
            ]);

        return $builds->toBase()->concat($products)->map(function ($item) {
            $item['image'] = $item['image'] ? Seo::url(parse_url($item['image'], PHP_URL_PATH)) : null;

            return $item;
        })->sortBy(fn ($item) => $item['price'] ?? PHP_INT_MAX)->values();
    }

    public static function budgets(Collection $items): Collection
    {
        // Agrupa por franjas de $10,000; los límites visibles son los precios reales de esta selección.
        return $items->whereNotNull('price')->groupBy(fn ($item) => (int) floor(round($item['price'] * 100) / 1000000))
            ->sortKeys()->map(fn ($group, $key) => [
                'id' => 'presupuesto-'.$key, 'min' => $group->min('price'), 'max' => $group->max('price'),
                'url' => $group->every(fn ($item) => $item['kind'] === 'product')
                    ? Seo::url('/tienda/pcs-armadas').'?'.http_build_query([
                        'min' => number_format($group->min('price'), 2, '.', ''),
                        'max' => number_format($group->max('price'), 2, '.', ''),
                    ]) : '#presupuesto-'.$key,
                'items' => $group->values(),
            ])->values();
    }

    private static function productHighlights(Product $product): array
    {
        // Solo se separa lo escrito en el nombre del catálogo; no se infieren piezas por modelo.
        $patterns = [
            'CPU' => '/(?:AMD\s+)?Ryzen\s+[3579]\s+\d{4}[A-Z]*(?:\s+3D)?|(?:Intel\s+)?Core\s+(?:i[3579][ -]+\d{4,5}[A-Z]*|Ultra\s+[579]\s+\d+[A-Z]*)/iu',
            'GPU' => '/(?:RTX|GTX)\s*\d{4}(?:\s*(?:Ti|SUPER))?|RX\s*\d{4}(?:\s*XT)?/iu',
            'RAM' => '/\b\d+\s*GB(?=\s+(?:DDR[345]|NV[123]|M\.?2|SSD|HDD|\d+(?:\.\d+)?\s*TB))/iu',
            'Almacenamiento' => '/\b\d+(?:\.\d+)?\s*TB\b|\b(?:SSD|HDD|NV[123]|M\.?2)\s+\d+\s*GB\b/iu',
        ];
        $out = [];
        foreach ($patterns as $label => $pattern) {
            preg_match($pattern, $product->name, $match);
            $out[] = ['label' => $label, 'value' => $match[0] ?? 'Consulta la ficha'];
        }

        return $out;
    }
}
