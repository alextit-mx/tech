<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Garantías dadas de alta a mano (venta que no pasó por el punto de venta): comprobante de compra, notas internas
 * y, por pieza, el producto del catálogo (opcional).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warranties', function (Blueprint $table) {
            $table->string('purchase_reference', 80)->nullable()->after('starts_at');
            $table->text('notes')->nullable()->after('terms');
        });
        Schema::table('warranty_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('warranty_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('warranty_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
        });
        Schema::table('warranties', function (Blueprint $table) {
            $table->dropColumn(['purchase_reference', 'notes']);
        });
    }
};
