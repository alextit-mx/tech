<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CashMovementRequest;
use App\Http\Requests\Admin\CloseCashSessionRequest;
use App\Http\Requests\Admin\OpenCashSessionRequest;
use App\Models\CashSession;
use App\Services\CashService;
use App\Support\Sat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CashController extends Controller
{
    public function index(Request $request, CashService $cash): Response
    {
        $session = CashSession::where('user_id', $request->user()->id)->whereNull('closed_at')->with('movements.user:id,name')->first();
        $selected = null;
        if ($request->filled('session')) {
            $request->validate(['session' => ['required', 'integer']]);
            $selected = CashSession::with('user:id,name', 'movements')->findOrFail($request->integer('session'));
            abort_unless($request->user()->can('view-all-cash') || $selected->user_id === $request->user()->id, 403);
        }
        $history = CashSession::with('user:id,name')
            ->when(! $request->user()->can('view-all-cash'), fn ($q) => $q->where('user_id', $request->user()->id))
            ->latest('opened_at')->latest('id')->paginate(20)->withQueryString();

        return Inertia::render('admin/Cash', [
            'session' => $session, 'summary' => $session ? $cash->summary($session) : null,
            'history' => $history, 'methods' => Sat::PAYMENT_LABELS,
            'allCash' => $request->user()->can('view-all-cash'),
            'inspected' => $selected ? ['session' => $selected, 'summary' => $cash->summary($selected)] : null,
        ]);
    }

    public function open(OpenCashSessionRequest $request, CashService $cash): RedirectResponse|JsonResponse
    {
        $cash->open($request->user(), $request->validated());

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'Caja abierta. Ya puedes cobrar ventas.');
    }

    public function move(CashMovementRequest $request, CashService $cash): RedirectResponse
    {
        $cash->move($request->user(), $request->validated());

        return back()->with('success', 'Movimiento registrado.');
    }

    public function drawer(Request $request, CashService $cash): JsonResponse
    {
        $cash->move($request->user(), ['type' => 'drawer', 'amount' => 0, 'reason' => 'Apertura manual']);

        return response()->json(['ok' => true]);
    }

    public function close(CloseCashSessionRequest $request, CashService $cash): RedirectResponse|JsonResponse
    {
        $cash->close($request->user(), $request->validated());

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'Corte guardado. Caja cerrada.');
    }
}
