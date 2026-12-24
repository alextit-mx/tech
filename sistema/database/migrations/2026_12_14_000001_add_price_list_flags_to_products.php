<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La lista del proveedor manda: lo que no viene en ella se oculta de la tienda (sin borrarse) y se marca para
     * avisar en las cotizaciones internas. Los productos dados de alta a mano pueden excluirse de la regla.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->date('price_list_missing_since')->nullable()->after('is_featured');
            $table->boolean('hidden_by_price_list')->default(false)->after('price_list_missing_since');
            $table->boolean('keep_without_price_list')->default(false)->after('hidden_by_price_list');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['price_list_missing_since', 'hidden_by_price_list', 'keep_without_price_list']);
        });
    }
};
