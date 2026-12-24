<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Los banners pasan a ser la publicidad del sitio: ubicación, páginas, ventana al entrar y conteo de vistas y clics. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            $table->string('placement', 20)->default('carousel')->after('id');
            $table->string('pages', 20)->default('all')->after('placement');
            $table->unsignedTinyInteger('delay_seconds')->default(4);
            $table->unsignedTinyInteger('duration_seconds')->default(10);
            $table->string('frequency', 10)->default('day');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->index(['placement', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            $table->dropIndex(['placement', 'is_active']);
            $table->dropColumn(['placement', 'pages', 'delay_seconds', 'duration_seconds', 'frequency', 'views', 'clicks']);
        });
    }
};
