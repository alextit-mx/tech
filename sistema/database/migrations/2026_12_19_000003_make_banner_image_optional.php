<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Un anuncio puede ser solo video: la imagen deja de ser obligatoria (la validación exige imagen o video). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', fn (Blueprint $table) => $table->string('image')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('banners', fn (Blueprint $table) => $table->string('image')->nullable(false)->change());
    }
};
