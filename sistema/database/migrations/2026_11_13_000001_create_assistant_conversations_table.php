<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Conversaciones del asistente del sitio, para que el dueño revise y mejore las respuestas. Se borran a los 30 días.
        Schema::create('assistant_conversations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->json('messages');
            $table->unsignedSmallInteger('message_count')->default(0);
            $table->foreignId('quote_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('cost_micro')->default(0);
            $table->timestamps();
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_conversations');
    }
};
