<?php

namespace App\Support\Hardware;

use App\Models\Product;
use App\Models\Setting;

class IcecatCoverage
{
    public const COLUMNS = [
        'brand' => 'Marca',
        'total' => 'Productos',
        'with_photos' => 'Con foto',
        'in_stock_without_photo' => 'Con existencias y sin foto',
        'found' => 'Encontrados en Icecat',
        'full' => 'Solo en Icecat de paga (403)',
        'missing' => 'No existen en Icecat (404)',
        'error' => 'Error de consulta',
        'no_code' => 'Sin código para buscar',
        'unqueried' => 'Sin resultado en caché',
    ];

    private const KEY = 'icecat_photo_coverage';

    public static function latest(): ?array
    {
        return json_decode(Setting::whereKey(self::KEY)->value('value') ?? 'null', true);
    }

    /** @return array{remaining: int, with_photos: int, total: int} */
    public static function refresh(Icecat $icecat): array
    {
        $brands = [];
        $progress = ['remaining' => 0, 'with_photos' => 0, 'total' => 0];
        $products = Product::select(['id', 'sku', 'name', 'brand_id', 'stock', 'stock_24h'])
            ->with(['brand:id,name', 'images:id,product_id'])->lazyById(200);
        foreach ($products as $product) {
            $brandId = $product->brand?->id;
            $key = $brandId ?? 0;
            $brands[$key] ??= [
                'brand_id' => $brandId, 'brand' => $product->brand?->name ?? 'Sin marca',
                ...array_fill_keys(array_slice(array_keys(self::COLUMNS), 1), 0),
            ];
            $hasPhoto = $product->images->isNotEmpty();
            ['status' => $status, 'pending' => $pending] = $icecat->inspect($product);

            $brands[$key]['total']++;
            $brands[$key]['with_photos'] += (int) $hasPhoto;
            $brands[$key]['in_stock_without_photo'] += (int) (! $hasPhoto && ($product->stock + $product->stock_24h) > 0);
            $brands[$key][$status]++;
            $progress['total']++;
            $progress['with_photos'] += (int) $hasPhoto;
            $progress['remaining'] += (int) $pending;
        }
        usort($brands, fn ($a, $b) => ($b['in_stock_without_photo'] <=> $a['in_stock_without_photo'])
            ?: strnatcasecmp($a['brand'], $b['brand']) ?: ($a['brand_id'] <=> $b['brand_id']));
        Setting::updateOrCreate(['key' => self::KEY], ['value' => json_encode([
            'date' => now()->toIso8601String(),
            'rows' => $brands,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);

        return $progress;
    }

    public static function values(array $row): array
    {
        return array_map(fn (string $column) => $row[$column], array_keys(self::COLUMNS));
    }
}
