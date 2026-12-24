<?php

use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marca de remate / caja abierta en cada producto (se recalcula al guardar, ver Product::looksOutlet). Con ella la
 * tienda, el carrito, las cotizaciones en línea, Arma tu PC y el asistente pueden ocultarlos con un solo ajuste.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_outlet')->default(false)->after('is_published');
            $table->index('is_outlet');
        });

        // Marca los que ya existen (incluidos los archivados).
        DB::table('products')->select(['id', 'sku', 'name', 'short_description'])->orderBy('id')
            ->chunkById(500, function ($rows) {
                $ids = collect($rows)->filter(fn ($p) => Product::looksOutlet($p->sku, $p->name, $p->short_description))->pluck('id');
                if ($ids->isNotEmpty()) {
                    DB::table('products')->whereIn('id', $ids->all())->update(['is_outlet' => true]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['is_outlet']);
            $table->dropColumn('is_outlet');
        });
    }
};
