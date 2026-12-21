<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Satu percobaan tombol "Nilai sekarang" per postingan (18 Des 2026), berhasil atau gagal. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sumber_konten', fn (Blueprint $table) => $table->timestamp('nilai_sekarang_pada')->nullable());
    }

    public function down(): void
    {
        Schema::table('sumber_konten', fn (Blueprint $table) => $table->dropColumn('nilai_sekarang_pada'));
    }
};
