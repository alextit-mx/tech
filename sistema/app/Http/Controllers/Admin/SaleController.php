<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelSaleRequest;
use App\Http\Requests\Admin\SaleFilterRequest;
use App\Http\Requests\Admin\SaleRequest;
use App\Http\Requests\Admin\SyncSaleRequest;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Services\CashService;
use App\Services\QuoteService;
use App\Services\SaleService;
use App\Support\Escpos\TicketRenderer;
use App\Support\ProductSearch;
use App\Support\Sat;
use App\Support\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    public function create(Request $request, CashService $cash): Response
    {
        $quote = $request->filled('quote') ? Quote::with('items.product', 'customer', 'sales:id,quote_id,folio')->findOrFail($request->integer('quote')) : null;
        $items = $quote?->items->map(fn ($item) => [
            ...$item->only(['product_id', 'sku', 'brand', 'model', 'description', 'quantity', 'unit_price', 'warranty']),
            'list_price' => $item->product?->price, 'stock' => $item->product?->stock ?? 0,
            'stock_24h' => $item->product?->stock_24h ?? 0, 'serials' => [],
            'current_price' => $item->product?->publicPrice(),
        ])->all() ?? [];

        $session = CashSession::where('user_id', $request->user()->id)->whereNull('closed_at')->first();

        return Inertia::render('admin/PointOfSale', [
            'session' => $session,
            'cashExpected' => fn () => $session ? $cash->summary($session)['expected'] : null,
            'customer' => $quote?->customer ?? Customer::generalPublic(),
            'quote' => $quote ? [
                ...$quote->only(['id', 'folio', 'discount', 'notes']),
                'expired' => $quote->valid_until?->endOfDay()->isPast() ?? false, 'sales' => $quote->sales,
            ] : null,
            'items' => $items, 'methods' => Sat::PAYMENT_LABELS, 'sat' => Sat::catalogs(),
        ]);
    }

    public function catalog(TicketRenderer $renderer, QuoteService $quotes): JsonResponse
    {
        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'products' => Product::with('brand')->get()->map(fn (Product $product) => [
                ...Arr::except($quotes->lineFromProduct($product), ['unit_cost']),
                'id' => $product->id, 'gtin' => $product->specs['gtin'] ?? null,
                'list_price' => $product->price, 'stock' => $product->stock, 'stock_24h' => $product->stock_24h, 'serials' => [],
            ]),
            'customer' => Customer::generalPublic()->only(['id', 'name', 'phone']),
            'ticket' => [
                ...Arr::except(Ticket::settings(), ['logo']),
                ...collect(['business_name', 'legal_name', 'rfc', 'address', 'phone'])->mapWithKeys(fn ($key) => [$key => (string) setting($key, $key === 'business_name' ? 'Tech Computer' : '')])->all(),
                'codepage' => (string) setting('ticket_codepage', '1252'),
                'drawer' => Ticket::drawerEnabled(), 'auto_print' => Ticket::autoPrint(),
                'public_url' => url('/venta'),
                'logos' => ['384' => $renderer->logoRaster(58), '576' => $renderer->logoRaster(80)],
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function sync(SyncSaleRequest $request, SaleService $sales): JsonResponse
    {
        $rows = $request->input('sales');
        foreach ($rows as $row) {
            abort_unless($row['user_id'] === $request->user()->id || $request->user()->role === 'owner', 403);
            $existing = Sale::where('client_uuid', $row['client_uuid'] ?? '')->first();
            abort_if($existing && $existing->user_id !== $row['user_id'], 403);
        }
        $results = [];
        foreach ($rows as $row) {
            try {
                $rules = (new SaleRequest)->rules();
                unset($rules['customer_id'], $rules['quote_id'], $rules['confirm_resale']);
                $rules['items.*.product_id'] = ['nullable', 'integer'];
                $rules['items.*.list_price'] = ['nullable', 'numeric', 'min:0', 'max:9999999.99', 'decimal:0,2'];
                $rules = [...$rules,
                    'client_uuid' => ['required', 'uuid'],
                    'public_token' => ['required', 'regex:/^[a-zA-Z0-9]{40}$/'],
                    'offline_ref' => ['required', 'regex:/^SC-[0-9]{6}-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{6}$/'],
                    'offline_at' => ['required', 'date', 'after_or_equal:'.now()->subDays(7)->toIso8601String(), 'before_or_equal:'.now()->addMinutes(5)->toIso8601String()],
                    'cash_session_id' => ['required', 'integer', 'exists:cash_sessions,id'],
                ];
                $data = Validator::make($row, $rules, [], (new SaleRequest)->attributes())->validate();
                $data['offline_at'] = CarbonImmutable::parse($data['offline_at'])->setTimezone(config('app.timezone'));
                $session = CashSession::findOrFail($data['cash_session_id']);
                abort_unless($session->user_id === $row['user_id'], 403);
                $sale = DB::transaction(function () use ($data, $row, $sales) {
                    User::whereKey($row['user_id'])->lockForUpdate()->firstOrFail();
                    $existing = Sale::where('client_uuid', $data['client_uuid'])->first();
                    $tokenSale = Sale::where('public_token', $data['public_token'])->first();
                    $alias = DB::table('sale_token_aliases')->where('token', $data['public_token'])->first();
                    $ref = Sale::where('offline_ref', $data['offline_ref'])->first();
                    if (($tokenSale && $tokenSale->id !== $existing?->id) || ($alias && $alias->sale_id !== $existing?->id) || ($ref && $ref->id !== $existing?->id)) {
                        throw ValidationException::withMessages(['offline_ref' => 'El folio provisional o token ya pertenece a otra venta. Conserva la venta y comunícate con el dueño.']);
                    }

                    return $sales->complete($data, User::findOrFail($row['user_id']), true);
                });
                $results[] = ['client_uuid' => $data['client_uuid'], 'folio' => $sale->folio, 'id' => $sale->id,
                    'cash_session_id' => $sale->cash_session_id,
                    'notice' => $sale->cashSession->closed_at ? 'Asignada a la caja cerrada; revisa el corte con el dueño.' : ($sale->cash_session_id !== $data['cash_session_id'] ? 'Asignada a la caja abierta del vendedor.' : null)];
            } catch (ValidationException $error) {
                $results[] = ['client_uuid' => $row['client_uuid'] ?? null, 'error' => collect($error->errors())->flatten()->implode(' ')];
            } catch (QueryException $error) {
                report($error);
                $results[] = ['client_uuid' => $row['client_uuid'] ?? null, 'error' => 'No se pudo guardar. Reintenta la sincronización.'];
            }
        }

        return response()->json(['results' => $results]);
    }

    public function products(Request $request, QuoteService $quotes): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:255'], 'exact' => ['sometimes', 'boolean']]);
        $query = Product::query();
        if ($request->boolean('exact')) {
            $query->where(fn ($q) => $q->where('sku', trim($data['q']))->orWhere('specs->gtin', trim($data['q'])));
        } else {
            ProductSearch::apply($query, $data['q']);
        }

        return response()->json($query->with('brand', 'images')->limit(20)->get()->map(fn (Product $product) => [
            ...Arr::except($quotes->lineFromProduct($product), ['unit_cost']),
            'list_price' => $product->price, 'stock' => $product->stock, 'stock_24h' => $product->stock_24h,
            'image' => $product->imageOrPlaceholder(), 'serials' => [],
        ]));
    }

    public function store(SaleRequest $request, SaleService $sales): RedirectResponse
    {
        $sale = $sales->complete($request->validated(), $request->user());

        return to_route('admin.sales.show', $sale)->with('success', "Venta {$sale->folio} cobrada.")->with('ticket_sale_id', $sale->id);
    }

    public function index(SaleFilterRequest $request): Response
    {
        $filters = $request->validated();
        $query = Sale::query()
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($filters['seller'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['method'] ?? null, fn ($q, $v) => $q->whereHas('payments', fn ($p) => $p->where('method', $v)))
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('folio', 'like', "%$v%")
                ->orWhere('offline_ref', 'like', "%$v%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$v%"))
                ->orWhereHas('items', fn ($i) => $i->where('serials', 'like', "%$v%"))));
        $totals = SalePayment::whereIn('sale_id', (clone $query)->where('status', 'completed')->select('id'))
            ->selectRaw('method, SUM(amount) as total')->groupBy('method')->pluck('total', 'method');

        return Inertia::render('admin/Sales', [
            'sales' => $query->with('customer:id,name', 'user:id,name')->latest()->paginate(25)->withQueryString(),
            'filters' => $filters, 'methods' => Sat::PAYMENT_LABELS, 'totals' => $totals,
            'sellers' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, Sale $sale): Response
    {
        $justCharged = $request->session()->pull('ticket_sale_id') === $sale->id;

        return Inertia::render('admin/Sale', [
            'sale' => $sale->load('items', 'payments', 'customer', 'user:id,name', 'quote:id,folio', 'warranty.items'),
            'methods' => Sat::PAYMENT_LABELS, 'canCancel' => $request->user()->can('cancel-sales'),
            'cashDrawerEnabled' => Ticket::drawerEnabled(),
            'justCharged' => $justCharged,
            'autoPrint' => Ticket::autoPrint() && $justCharged,
        ]);
    }

    public function cancel(CancelSaleRequest $request, Sale $sale, SaleService $sales): RedirectResponse
    {
        $sales->cancel($sale, $request->user(), $request->validated('cancel_reason'));

        return back()->with('success', 'Venta cancelada. Se regresaron las existencias y se anuló la garantía.');
    }
}
