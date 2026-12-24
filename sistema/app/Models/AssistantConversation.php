<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Conversación del asistente del sitio. Trae nombres y teléfonos que escribe el cliente: solo la ve el dueño y se borra a los 30 días. */
class AssistantConversation extends Model
{
    use Prunable;

    public const RETENTION_DAYS = 30;

    protected $fillable = ['uuid', 'messages', 'message_count', 'quote_id', 'cost_micro'];

    protected function casts(): array
    {
        return ['messages' => 'array', 'message_count' => 'integer', 'cost_micro' => 'integer'];
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function prunable(): Builder
    {
        return static::where('updated_at', '<', now()->subDays(self::RETENTION_DAYS));
    }
}
