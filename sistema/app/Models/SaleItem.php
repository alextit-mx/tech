<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItem extends Model
{
    protected $fillable = ['sale_id', 'product_id', 'sku', 'brand', 'model', 'description', 'quantity', 'list_price', 'unit_price', 'total', 'base', 'tax', 'warranty', 'serials', 'stock_taken', 'stock_24h_taken', 'sat_product_key', 'sat_unit_key'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'list_price' => 'decimal:2', 'unit_price' => 'decimal:2', 'total' => 'decimal:2', 'base' => 'decimal:2', 'tax' => 'decimal:2', 'serials' => 'array', 'stock_taken' => 'integer', 'stock_24h_taken' => 'integer'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
