<?php

namespace App\Services;

use App\Models\CashSession;
use App\Models\SalePayment;
use App\Models\User;
use App\Support\Sat;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashService
{
    public function open(User $user, array $data): CashSession
    {
        return DB::transaction(function () use ($user, $data) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (CashSession::where('user_id', $user->id)->whereNull('closed_at')->exists()) {
                throw ValidationException::withMessages(['opening_amount' => 'Ya tienes una caja abierta.']);
            }

            return CashSession::create([
                'user_id' => $user->id, 'open_user_id' => $user->id, 'opened_at' => now(),
                'opening_amount' => $data['opening_amount'],
            ]);
        }, 3);
    }

    public function current(User $user): CashSession
    {
        User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        $session = CashSession::where('user_id', $user->id)->whereNull('closed_at')->lockForUpdate()->first();
        if (! $session) {
            throw ValidationException::withMessages(['cash_session' => 'Abre tu caja antes de continuar.']);
        }

        return $session;
    }

    public function summary(CashSession $session): array
    {
        // Una cancelación conserva el cobro original: su salida se registra como reembolso.
        $payments = SalePayment::whereHas('sale', fn ($q) => $q->where('cash_session_id', $session->id))
            ->selectRaw('method, SUM(amount) as total')->groupBy('method')->pluck('total', 'method');
        $totals = collect(Sat::PAYMENT_LABELS)->map(fn ($label, $method) => (float) ($payments[$method] ?? 0))->all();
        $movements = $session->movements()->selectRaw('type, SUM(amount) as total')->groupBy('type')->pluck('total', 'type');
        $in = (float) ($movements['in'] ?? 0);
        $out = (float) ($movements['out'] ?? 0);
        $refund = (float) ($movements['refund'] ?? 0);

        return ['payments' => $totals, 'in' => $in, 'out' => $out, 'refund' => $refund,
            'expected' => round((float) $session->opening_amount + $totals['cash'] + $in - $out - $refund, 2)];
    }

    public function move(User $user, array $data): void
    {
        DB::transaction(function () use ($user, $data) {
            $this->current($user)->movements()->create([...$data, 'user_id' => $user->id]);
        }, 3);
    }

    public function close(User $user, array $data): void
    {
        DB::transaction(function () use ($user, $data) {
            $session = $this->current($user);
            $expected = $this->summary($session)['expected'];
            $session->update([
                'closed_at' => now(), 'open_user_id' => null, 'counted_amount' => $data['counted_amount'],
                'expected_amount' => $expected, 'difference' => round((float) $data['counted_amount'] - $expected, 2),
                'notes' => $data['notes'] ?? null,
            ]);
        }, 3);
    }
}
