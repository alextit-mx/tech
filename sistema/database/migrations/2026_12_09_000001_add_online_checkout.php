<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Venta en línea sobre la cotización: envío elegido (Envia.com o recoger en tienda) y pagos con Mercado Pago.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->json('shipping')->nullable();            // {mode, carrier, service, description, days, price, address{...}}
            $table->string('payment_status', 20)->nullable(); // pending | paid | rejected | review
            $table->timestamp('paid_at')->nullable();
        });

        Schema::create('quote_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20)->default('mercado_pago');
            $table->uuid('reference')->unique();             // external_reference en Mercado Pago
            $table->string('preference_id')->nullable();
            $table->string('payment_id', 40)->nullable()->unique();
            $table->string('status', 20)->default('created'); // created | pending | approved | rejected | cancelled | refunded | review
            $table->string('status_detail')->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('MXN');
            $table->json('payload')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('weight_kg', 8, 2)->nullable();   // para cotizar envío; sin dato se usa el predeterminado
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('weight_kg'));
        Schema::dropIfExists('quote_payments');
        Schema::table('quotes', fn (Blueprint $table) => $table->dropColumn(['shipping', 'payment_status', 'paid_at']));
    }
};
