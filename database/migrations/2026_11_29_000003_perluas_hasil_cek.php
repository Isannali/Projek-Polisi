<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Hasil cek mendapat jalur "belum terverifikasi" dan "di luar kewenangan" beserta alasannya (blueprint hlm 4). */
    public function up(): void
    {
        Schema::table('hasil_cek', function (Blueprint $table) {
            $table->string('hasil', 30)->change();
            $table->text('alasan')->nullable();
        });
    }

    public function down(): void
    {
        // Lebar kolom hasil tidak dikecilkan lagi supaya baris yang sudah ada tidak terpotong.
        Schema::table('hasil_cek', fn (Blueprint $table) => $table->dropColumn('alasan'));
    }
};
