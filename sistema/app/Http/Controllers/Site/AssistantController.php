<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\Assistant\ChatAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssistantController extends Controller
{
    public function history(Request $request, ChatAssistant $assistant): JsonResponse
    {
        return response()->json([...$assistant->history($request->session()), 'available' => ChatAssistant::available()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function message(Request $request, ChatAssistant $assistant): JsonResponse
    {
        // Campo trampa: los bots lo llenan, las personas no lo ven.
        if ($request->filled('website')) {
            return response()->json(['reply' => 'Listo.', 'cards' => [], 'quote' => null, 'limited' => false]);
        }
        $data = $request->validate(['mensaje' => ['required', 'string', 'max:500']], [], ['mensaje' => 'mensaje']);
        // En hosting compartido set_time_limit puede estar deshabilitada; en PHP 8 llamarla así sería un error fatal.
        if (function_exists('set_time_limit')) {
            @set_time_limit(90);
        }

        return response()->json($assistant->reply($request->session(), trim($data['mensaje'])))
            ->header('Cache-Control', 'private, no-store');
    }

    public function reset(Request $request, ChatAssistant $assistant): JsonResponse
    {
        $assistant->reset($request->session());

        return response()->json(['ok' => true]);
    }
}
