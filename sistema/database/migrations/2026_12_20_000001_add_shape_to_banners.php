<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Forma de la ventana al entrar: automática (según el video o la imagen), horizontal, vertical o cuadrada. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', fn (Blueprint $table) => $table->string('shape', 12)->default('auto')->after('frequency'));
    }

    public function down(): void
    {
        Schema::table('banners', fn (Blueprint $table) => $table->dropColumn('shape'));
    }
};
