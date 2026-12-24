<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EscposTicketRequest;
use App\Models\CashSession;
use App\Models\Sale;
use App\Services\CashService;
use App\Support\Escpos\TicketRenderer;
use App\Support\Sat;
use App\Support\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TicketController extends Controller
{
    public function saleEscpos(EscposTicketRequest $request, Sale $sale, TicketRenderer $renderer): JsonResponse
    {
        $width = (int) $request->validated('ancho', Ticket::settings()['width']);

        return response()->json(['data' => base64_encode($renderer->sale($sale, $width, $request->boolean('cajon')))])->header('Cache-Control', 'private, no-store');
    }

    public function cashEscpos(EscposTicketRequest $request, CashSession $cashSession, CashService $cash, TicketRenderer $renderer): JsonResponse
    {
        abort_unless($request->user()->can('view-all-cash') || $cashSession->user_id === $request->user()->id, 403);
        abort_unless($cashSession->closed_at, 404);
        $width = (int) $request->validated('ancho', Ticket::settings()['width']);

        return response()->json(['data' => base64_encode($renderer->cash($cashSession, $cash->summary($cashSession), $width))])->header('Cache-Control', 'private, no-store');
    }

    public function sale(Sale $sale): Response
    {
        $publicUrl = url('/venta/'.$sale->public_token);

        return response()->view('tickets.sale', [
            ...Ticket::settings(), 'sale' => $sale->load('items', 'payments', 'customer', 'user:id,name', 'warranty'),
            'methods' => Sat::PAYMENT_LABELS, 'publicUrl' => $publicUrl, 'qr' => Ticket::qr($publicUrl),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function cash(Request $request, CashSession $cashSession, CashService $cash): Response
    {
        abort_unless($request->user()->can('view-all-cash') || $cashSession->user_id === $request->user()->id, 403);
        abort_unless($cashSession->closed_at, 404);

        return response()->view('tickets.cash', [
            ...Ticket::settings(), 'session' => $cashSession->load('user:id,name', 'movements'),
            'summary' => $cash->summary($cashSession), 'methods' => Sat::PAYMENT_LABELS,
        ])->header('Cache-Control', 'private, no-store');
    }
}
