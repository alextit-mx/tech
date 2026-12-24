<?php

namespace App\Models;

use App\Support\ProductSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class Product extends Model
{
    use HasFactory;
    use SoftDeletes;

    public bool $modelFromIcecat = false;

    protected $fillable = ['sku', 'name', 'model', 'model_source', 'slug', 'category_id', 'brand_id', 'short_description', 'description', 'cost', 'cost_currency', 'price', 'price_mode', 'stock', 'stock_24h', 'is_published', 'is_featured', 'specs', 'spec_sources', 'spec_conflicts', 'warranty_months', 'keep_without_price_list'];

    protected function casts(): array
    {
        return ['cost' => 'decimal:2', 'price' => 'decimal:2', 'stock' => 'integer', 'stock_24h' => 'integer', 'is_published' => 'boolean', 'is_outlet' => 'boolean', 'is_featured' => 'boolean', 'specs' => 'array', 'spec_sources' => 'array', 'spec_conflicts' => 'array', 'warranty_months' => 'integer',
            'price_list_missing_since' => 'date', 'hidden_by_price_list' => 'boolean', 'keep_without_price_list' => 'boolean'];
    }

    public const CRITICAL_SPECS = [
        'cpu' => ['socket', 'series', 'tdp_w', 'power_w', 'igpu', 'tier'],
        'motherboard' => ['socket', 'chipset', 'memory_type', 'form_factor', 'ram_slots'],
        'ram' => ['memory_type', 'capacity_gb', 'modules'],
        'gpu' => ['tdp_w', 'recommended_psu_w', 'length_mm', 'power_connector', 'tier'],
        'psu' => ['watts', 'certification', 'pcie_16pin', 'pcie_8pin'],
        'cooler' => ['sockets', 'max_tdp_w'],
        'case' => ['form_factors', 'max_gpu_length_mm', 'includes_psu'],
        'storage' => ['type', 'capacity_gb'],
    ];

    public function estimatedSpecs(): array
    {
        $missing = array_filter(self::CRITICAL_SPECS[$this->category?->builder_slot] ?? [], fn ($key) => ! array_key_exists($key, $this->specs ?? []) || ($this->specs[$key] ?? null) === null || ($this->specs[$key] ?? null) === '' || ! in_array($this->spec_sources[$key] ?? null, ['manual', 'icecat', 'tabla', 'nombre'], true));

        return array_values(array_unique([...$missing, ...array_column($this->spec_conflicts ?? [], 'field')]));
    }

    public function specsVerified(): bool
    {
        return $this->estimatedSpecs() === [];
    }

    public function compatibilityPart(): array
    {
        if (! $this->category?->builder_slot) {
            return ['specs' => [], 'estimated' => []];
        }

        return ['specs' => $this->specs ?? [], 'estimated' => array_values(array_unique([...$this->estimatedSpecs(), ...array_keys(array_filter($this->spec_sources ?? [], fn ($source) => $source === 'supuesto'))]))];
    }

    /**
     * Lo que puede ver y cotizar el público (tienda, búsqueda, carrito, Arma tu PC y asistente IA).
     * Si el dueño ocultó los remates y la caja abierta, tampoco aparecen.
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_published', true)->whereHas('category', fn ($q) => $q->where('is_visible', true))->outletAllowed();
    }

    /** Sin remates ni caja abierta cuando el ajuste «Mostrar remates y caja abierta» está apagado. */
    public function scopeOutletAllowed(Builder $query): Builder
    {
        return static::outletVisible() ? $query : $query->where($query->qualifyColumn('is_outlet'), false);
    }

    /** Ajuste global (Configuración y la subida del Excel de precios). Por omisión, sí se muestran. */
    public static function outletVisible(): bool
    {
        return (string) setting('outlet_visible', '1') !== '0';
    }

    /** Guarda el ajuste y renueva lo que depende de él. */
    public static function setOutletVisible(bool $visible): void
    {
        Setting::updateOrCreate(['key' => 'outlet_visible'], ['value' => $visible ? '1' : '0']);
        Cache::forget('setting:outlet_visible');
        Cache::forget('shop.home');
    }

    /**
     * ¿Es remate o caja abierta? Por el SKU del proveedor (OB…, REM…) o porque la nota o el nombre lo dicen
     * (p. ej. «CAJA ABIERTA DESCONTINUADA …» o «… OPEN BOX …»).
     */
    public static function looksOutlet(?string $sku, ?string $name, ?string $note): bool
    {
        if (preg_match('/^(OB|REM)\d/i', trim((string) $sku)) === 1) {
            return true;
        }

        return preg_match('/caja\s+abierta|\bremates?\b|\bopen\s*box\b/iu', $name.' '.$note) === 1;
    }

    /** Para la página del producto: lo mismo que publiclyVisible, sobre un modelo ya cargado. */
    public function isPubliclyVisible(): bool
    {
        return $this->is_published && $this->category?->is_visible && (! $this->is_outlet || static::outletVisible());
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort');
    }

    public function priceChanges(): HasMany
    {
        return $this->hasMany(PriceChange::class)->latest();
    }

    public function builds(): BelongsToMany
    {
        return $this->belongsToMany(Build::class)->withPivot('slot', 'quantity');
    }

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            // Si alguien lo vuelve a publicar a mano, deja de contar como «oculto por la lista».
            if ($product->isDirty('is_published') && $product->is_published && $product->hidden_by_price_list && ! $product->isDirty('hidden_by_price_list')) {
                $product->hidden_by_price_list = false;
            }
            if ($product->isDirty('model') && ! $product->isDirty('model_source')) {
                $product->model_source = $product->modelFromIcecat ? 'icecat' : 'manual';
            }
            foreach (['brand', 'category'] as $relation) {
                if ($product->isDirty($relation.'_id')) {
                    $product->unsetRelation($relation);
                }
            }
            $product->search_text = ProductSearch::text($product);
            $product->is_outlet = static::looksOutlet($product->sku, $product->name, $product->short_description);
        });
        // La portada de la tienda se guarda 5 min en caché; cualquier cambio de producto la renueva.
        static::saved(function (Product $product) {
            $product->modelFromIcecat = false;
            Cache::forget('shop.home');
        });
        static::deleted(fn () => Cache::forget('shop.home'));
    }

    /** Insignia de condición para la tienda (viene de la lista de precios en short_description). */
    public function condition(): ?string
    {
        return preg_match('/caja abierta|remate|descontinuad/i', (string) $this->short_description) ? $this->short_description : null;
    }

    /** Precio para el público: null si el producto se cotiza. */
    public function publicPrice(): ?float
    {
        return $this->price_mode === 'show' && $this->price !== null ? (float) $this->price : null;
    }

    /** stock = en el local (entrega inmediata); stock_24h = llega al día siguiente. */
    public function stockLabel(): string
    {
        return match ($this->stockLevel()) {
            'ok' => 'Entrega inmediata',
            'low' => 'Disponible en 24 horas',
            default => 'Sobre pedido',
        };
    }

    /** ok (verde) · low (ámbar) · none (gris): lo usan las etiquetas de tienda, ficha, carrito y configurador. */
    public function stockLevel(): string
    {
        return $this->stock > 0 ? 'ok' : ($this->stock_24h > 0 ? 'low' : 'none');
    }

    public function imageUrl(): ?string
    {
        $path = $this->images->first()?->path;

        return $path ? asset('uploads/'.$path) : null;
    }

    /** Foto del producto o la imagen genérica de la marca. */
    public function imageOrPlaceholder(): string
    {
        return $this->imageUrl() ?? asset('img/producto-sin-foto.svg');
    }

    public function costInMxn(): ?float
    {
        return $this->cost === null ? null : (float) $this->cost * ($this->cost_currency === 'USD' ? (float) setting('exchange_rate', 1) : 1);
    }

    public function margin(): ?float
    {
        $net = $this->price === null ? null : (float) $this->price / 1.16;
        $cost = $this->costInMxn();

        return $net && $cost !== null ? ($net - $cost) / $net : null;
    }
}
