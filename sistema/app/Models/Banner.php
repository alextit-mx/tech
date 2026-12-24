<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Publicidad del sitio: carrusel de la tienda, ventana al entrar o franja antes del pie de página.
 * Cada anuncio cuenta sus vistas y clics.
 */
class Banner extends Model
{
    /** Ubicaciones disponibles (clave => nombre en el portal). */
    public const PLACEMENTS = [
        'carousel' => 'Carrusel de la tienda',
        'popup' => 'Ventana al entrar',
        'footer' => 'Antes del pie de página',
    ];

    /** En qué páginas aparece la ventana o la franja. */
    public const PAGES = [
        'all' => 'Todo el sitio',
        'home' => 'Solo la portada',
        'shop' => 'Tienda y productos',
    ];

    /** Cada cuánto se vuelve a mostrar la misma ventana a una persona. */
    public const FREQUENCIES = [
        'session' => 'Una vez por visita',
        'day' => 'Una vez al día',
        'week' => 'Una vez por semana',
    ];

    /** Forma de la ventana al entrar. «auto» usa la del video (si hay) o la de la imagen. */
    public const SHAPES = [
        'auto' => 'Automática',
        'horizontal' => 'Horizontal (16:9)',
        'vertical' => 'Vertical (9:16)',
        'square' => 'Cuadrada',
    ];

    protected $fillable = [
        'placement', 'pages', 'image', 'image_mobile', 'video', 'alt', 'link', 'sort', 'is_active', 'show_text',
        'starts_at', 'ends_at', 'delay_seconds', 'duration_seconds', 'frequency', 'shape',
    ];

    protected $appends = ['image_url', 'image_mobile_url', 'video_url'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean', 'show_text' => 'boolean', 'starts_at' => 'date', 'ends_at' => 'date',
            'sort' => 'integer', 'delay_seconds' => 'integer', 'duration_seconds' => 'integer',
            'views' => 'integer', 'clicks' => 'integer',
        ];
    }

    /** Activos y dentro de su vigencia (si la tienen). */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhereDate('starts_at', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', today()))
            ->orderBy('sort')->orderBy('id');
    }

    public function scopePlacement(Builder $query, string $placement): Builder
    {
        return $query->where('placement', $placement);
    }

    protected static function booted(): void
    {
        // La ventana y la franja se guardan 5 min en caché; cualquier cambio las renueva al momento.
        static::saved(fn () => Cache::forget('ads.layout'));
        static::deleted(fn () => Cache::forget('ads.layout'));
    }

    /**
     * Ventana al entrar y franja antes del pie vigentes, como arreglos (en caché 5 min).
     *
     * @return list<array<string, mixed>>
     */
    public static function forLayout(): array
    {
        return Cache::remember('ads.layout', 300, fn () => static::live()->whereIn('placement', ['popup', 'footer'])->get()
            ->map(fn (Banner $ad) => [
                'id' => $ad->id, 'placement' => $ad->placement, 'pages' => $ad->pages, 'alt' => $ad->alt,
                'link' => $ad->link, 'image' => $ad->image_url, 'image_mobile' => $ad->image_mobile_url,
                'video' => $ad->video_url, 'video_type' => $ad->video_type,
                'delay' => $ad->delay_seconds, 'duration' => $ad->duration_seconds, 'frequency' => $ad->frequency,
                'shape' => $ad->shape ?: 'auto',
            ])->all());
    }

    /** Enlace a otro sitio: se marca como patrocinado para Google. */
    public static function isExternal(?string $link): bool
    {
        $host = parse_url((string) $link, PHP_URL_HOST);

        return is_string($host) && strcasecmp($host, (string) request()->getHost()) !== 0;
    }

    /** Null si el anuncio es solo video. */
    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('uploads/'.$this->image) : null;
    }

    public function getImageMobileUrlAttribute(): ?string
    {
        return $this->image_mobile ? asset('uploads/'.$this->image_mobile) : null;
    }

    public function getVideoUrlAttribute(): ?string
    {
        return $this->video ? asset('uploads/'.$this->video) : null;
    }

    /** Tipo para <source type="…">: el navegador elige sin descargar el archivo. */
    public function getVideoTypeAttribute(): ?string
    {
        return $this->video ? (str_ends_with(strtolower($this->video), '.webm') ? 'video/webm' : 'video/mp4') : null;
    }
}
