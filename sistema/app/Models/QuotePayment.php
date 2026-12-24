<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un intento de pago en línea (Mercado Pago) de una cotización. */
class QuotePayment extends Model
{
    protected $fillable = ['quote_id', 'provider', 'reference', 'preference_id', 'payment_id', 'status', 'status_detail',
        'amount', 'currency', 'payload', 'paid_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'payload' => 'array', 'paid_at' => 'datetime'];
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }
}
