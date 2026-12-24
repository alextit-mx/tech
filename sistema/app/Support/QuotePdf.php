<?php

namespace App\Support;

use App\Models\Quote;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class QuotePdf
{
    public static function download(Quote $quote): Response
    {
        $quote->loadMissing('items', 'customer', 'user');

        return Pdf::stream('pdf.quote', ['quote' => $quote], $quote->folio.'.pdf');
    }

    public static function withAnnex(Quote $quote): Response
    {
        $quote->loadMissing('customer', 'user');

        return Pdf::stream('pdf.quote', ['quote' => $quote, 'annexCards' => self::annexCards($quote)], $quote->folio.'-anexos.pdf');
    }

    public static function annexCards(Quote $quote): Collection
    {
        $quote->loadMissing('items.product.brand', 'items.product.images');

        return $quote->items
            ->groupBy(fn ($item) => $item->product_id ? 'product:'.$item->product_id : 'item:'.$item->id)
            ->map(function ($items) {
                $item = $items->first();
                $product = $item->product;

                // Solo datos de la ficha: los precios y costos nunca llegan al anexo.
                return [
                    'name' => $product?->name ?: $item->description,
                    'brand' => $product?->brand?->name ?: $item->brand,
                    'model' => $product?->model ?: $item->model,
                    'sku' => $product?->sku ?: $item->sku,
                    'description' => $product ? Str::limit(Str::squish(strip_tags($product->short_description ?: $product->description ?: '')), 350, preserveWords: true) : null,
                    'image' => $product ? Pdf::uploadsImagePath($product->images->first()?->path) : null,
                    'specs' => BuilderSpecs::display($product?->specs ?? [])->filter(fn ($spec) => filled($spec[1]))->take(10),
                    'warranty' => $product?->warranty_months ? $product->warranty_months.' '.($product->warranty_months === 1 ? 'mes' : 'meses') : $item->warranty,
                    'quantity' => $items->sum('quantity'),
                ];
            })->values();
    }
}
