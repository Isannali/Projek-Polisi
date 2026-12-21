<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tanda Autonomus "perlu ditangani Polri" per postingan (9 Des 2026): syarat Data Potensi Viral. null = belum dinilai. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sumber_konten', fn (Blueprint $table) => $table->boolean('perlu_polri')->nullable());
    }

    public function down(): void
    {
        Schema::table('sumber_konten', fn (Blueprint $table) => $table->dropColumn('perlu_polri'));
    }
};
