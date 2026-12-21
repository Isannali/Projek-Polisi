<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Penanda cek ulang otomatis netral/positif berisiko (18 Des 2026): satu percobaan per postingan, berhasil atau gagal. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sumber_konten', fn (Blueprint $table) => $table->timestamp('cek_berisiko_pada')->nullable());
    }

    public function down(): void
    {
        Schema::table('sumber_konten', fn (Blueprint $table) => $table->dropColumn('cek_berisiko_pada'));
    }
};
