<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            // NULL permite varios cortes; el ID del usuario impide dos cajas abiertas incluso en concurrencia.
            $table->foreignId('open_user_id')->nullable()->unique()->constrained('users');
            $table->timestamp('opened_at');
            $table->decimal('opening_amount', 12, 2);
            $table->timestamp('closed_at')->nullable();
            $table->decimal('counted_amount', 12, 2)->nullable();
            $table->decimal('expected_amount', 12, 2)->nullable();
            $table->decimal('difference', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('folio')->unique();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('quote_id')->nullable()->constrained();
            $table->foreignId('cash_session_id')->constrained();
            $table->string('status', 20)->default('completed')->index();
            foreach (['subtotal', 'tax', 'discount', 'total'] as $column) {
                $table->decimal($column, 12, 2)->default(0);
            }
            $table->string('public_token', 40)->unique();
            $table->text('notes')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->text('cancel_reason')->nullable();
            $table->string('invoice_status', 20)->default('none');
            $table->timestamps();
            $table->index(['created_at', 'user_id']);
        });
        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sku', 60)->nullable();
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('description');
            $table->unsignedInteger('quantity');
            $table->decimal('list_price', 12, 2)->nullable();
            foreach (['unit_price', 'total', 'base', 'tax'] as $column) {
                $table->decimal($column, 12, 2);
            }
            $table->string('warranty')->nullable();
            $table->json('serials')->nullable();
            $table->unsignedInteger('stock_taken')->default(0);
            $table->unsignedInteger('stock_24h_taken')->default(0);
            $table->string('sat_product_key')->nullable();
            $table->string('sat_unit_key')->nullable();
            $table->timestamps();
        });
        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained();
            $table->string('method', 20)->index();
            $table->decimal('amount', 12, 2);
            $table->decimal('received', 12, 2)->nullable();
            $table->decimal('change', 12, 2)->nullable();
            $table->string('reference')->nullable();
            $table->timestamps();
        });
        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_session_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('type', 20);
            $table->decimal('amount', 12, 2);
            $table->string('reason');
            $table->foreignId('sale_id')->nullable()->constrained();
            $table->timestamps();
        });
        Schema::table('warranties', function (Blueprint $table) {
            $table->foreignId('sale_id')->nullable()->unique()->constrained();
        });
    }

    public function down(): void
    {
        Schema::table('warranties', function (Blueprint $table) {
            $table->dropUnique(['sale_id']);
            $table->dropConstrainedForeignId('sale_id');
        });
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('cash_sessions');
    }
};
