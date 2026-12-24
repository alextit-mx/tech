<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Support\Sat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OfflineInquiryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/OfflineInquiry');
    }

    public function data(Request $request): JsonResponse
    {
        // Listas explícitas: ni siquiera el dueño descarga costos, proveedores o notas internas.
        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'products' => Product::with('brand:id,name', 'category:id,name')->orderBy('id')->get()
                ->map(fn (Product $product) => [
                    ...$product->only(['id', 'sku', 'model', 'price', 'stock', 'stock_24h', 'warranty_months', 'is_published']),
                    'brand' => $product->brand?->name,
                    'description' => $product->name,
                    'category' => $product->category?->name,
                ]),
            'customers' => Customer::orderBy('id')->get(['id', 'name', 'phone', 'email', 'rfc']),
            // El filtro «solo las mías» del listado es opcional; todos pueden consultar las demás.
            'quotes' => Quote::where('created_at', '>=', now()->subDays(90))
                ->with('customer:id,name', 'items:id,quote_id,description,quantity,unit_price,line_total,sort')
                ->latest()->get()->map(fn (Quote $quote) => [
                    ...$quote->only(['id', 'folio', 'total']),
                    'date' => $quote->created_at->toIso8601String(),
                    'customer' => $quote->customer?->name,
                    'status' => (Quote::STATUSES + ['expired' => 'Vencida'])[$quote->display_status],
                    'valid_until' => $quote->valid_until?->toDateString(),
                    'items' => $quote->items->map(fn ($item) => [
                        ...$item->only(['description', 'quantity', 'unit_price']), 'total' => $item->line_total,
                    ]),
                ]),
            'sales' => $request->user()->can('sell') ? Sale::where('created_at', '>=', now()->subDays(30))
                ->with('customer:id,name', 'user:id,name', 'items:id,sale_id,description,quantity,unit_price,total', 'payments:id,sale_id,method,amount')
                ->latest()->get()->map(fn (Sale $sale) => [
                    ...$sale->only(['id', 'folio', 'offline_ref', 'total']),
                    'date' => $sale->created_at->toIso8601String(),
                    'customer' => $sale->customer?->name,
                    'seller' => $sale->user?->name,
                    'status' => $sale->status === 'cancelled' ? 'Cancelada' : 'Cobrada',
                    'payments' => $sale->payments->map(fn ($payment) => [
                        'method' => Sat::PAYMENT_LABELS[$payment->method], 'amount' => $payment->amount,
                    ]),
                    'items' => $sale->items->map(fn ($item) => $item->only(['description', 'quantity', 'unit_price', 'total'])),
                ]) : [],
        ])->header('Cache-Control', 'private, no-store');
    }
}
