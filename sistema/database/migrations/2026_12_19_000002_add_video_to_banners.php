<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Video opcional en la publicidad: se reproduce solo y en silencio; la imagen queda como portada. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', fn (Blueprint $table) => $table->string('video')->nullable()->after('image_mobile'));
    }

    public function down(): void
    {
        Schema::table('banners', fn (Blueprint $table) => $table->dropColumn('video'));
    }
};
