<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->unique();
            $table->string('offline_ref')->nullable()->unique();
            $table->timestamp('offline_at')->nullable();
        });
        // Conserva ambos QR cuando el cobro llegó pero su respuesta se perdió.
        Schema::create('sale_token_aliases', function (Blueprint $table) {
            $table->string('token', 40)->primary();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_token_aliases');
        Schema::table('sales', function (Blueprint $table) {
            $table->dropUnique(['client_uuid']);
            $table->dropUnique(['offline_ref']);
            $table->dropColumn(['client_uuid', 'offline_ref', 'offline_at']);
        });
    }
};
