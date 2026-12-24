<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SaleController extends Controller
{
    public function show(string $token): Response
    {
        $sale = Sale::with('items', 'customer:id,name', 'warranty.items')->where(fn ($q) => $q->where('public_token', $token)->orWhereIn('id', DB::table('sale_token_aliases')->select('sale_id')->where('token', $token)))->firstOrFail();
        $initials = Str::of($sale->customer?->name ?? '')->squish()->explode(' ')
            ->filter()->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)).'.')->implode(' ');

        return response()->view('site.sale', [
            'folio' => $sale->folio, 'date' => $sale->created_at, 'cancelled' => $sale->status === 'cancelled',
            'initials' => $initials, 'total' => $sale->total,
            'items' => $sale->items->map(fn ($item) => $item->only(['description', 'quantity', 'total'])),
            'warrantyFolio' => $sale->warranty?->folio,
            'pieces' => $sale->warranty?->items->map(fn ($piece) => [
                'description' => $piece->description, 'serial' => $piece->serial,
                'months' => $piece->months, 'expires' => $piece->endsAt()->format('d/m/Y'),
                'status' => $sale->status === 'cancelled' || $sale->warranty->voided_at ? 'Anulada' : ($piece->isActive() ? 'Vigente' : 'Vencida'),
            ]) ?? collect(),
        ])->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
