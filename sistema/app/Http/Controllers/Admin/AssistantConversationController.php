<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AssistantConversation;
use App\Services\Assistant\ChatAssistant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Conversaciones del asistente del sitio, para que el dueño vea qué pregunta la gente y corrija al asistente. */
class AssistantConversationController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('manage-settings');
        $withQuote = $request->boolean('con_cotizacion');
        $since = now()->subDays(AssistantConversation::RETENTION_DAYS);

        $conversations = AssistantConversation::with('quote:id,folio')
            ->when($withQuote, fn ($q) => $q->whereNotNull('quote_id'))
            ->latest('updated_at')->paginate(20)->withQueryString()
            ->through(fn (AssistantConversation $c) => [
                'id' => $c->id,
                'updated_at' => $c->updated_at->toIso8601String(),
                'message_count' => $c->message_count,
                'cost' => round($c->cost_micro / 1_000_000, 4),
                'quote' => $c->quote ? ['id' => $c->quote->id, 'folio' => $c->quote->folio] : null,
                'preview' => mb_substr((string) (collect($c->messages)->firstWhere('role', 'user')['text'] ?? ''), 0, 120),
                'messages' => $c->messages,
            ]);

        return Inertia::render('admin/AssistantConversations', [
            'conversations' => $conversations,
            'filters' => ['con_cotizacion' => $withQuote],
            'stats' => [
                'total' => AssistantConversation::where('updated_at', '>=', $since)->count(),
                'with_quote' => AssistantConversation::where('updated_at', '>=', $since)->whereNotNull('quote_id')->count(),
                'cost_month' => round(AssistantConversation::where('updated_at', '>=', $since)->sum('cost_micro') / 1_000_000, 2),
                'spent_today' => round(ChatAssistant::spentToday(), 3),
                'daily_budget' => (float) config('services.assistant.daily_budget_usd'),
                'model' => ChatAssistant::model(),
                'retention_days' => AssistantConversation::RETENTION_DAYS,
            ],
        ]);
    }
}
