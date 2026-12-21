<?php

use App\Services\Ews\LevelOtomatis;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Skor EWS ditambah indikator narasi postingan (narasi 50%, komentar 30%, share 15%, tayangan 5%). Alert lama dihitung
     * ulang sekali tanpa notifikasi naik level, supaya antrean tidak dibanjiri bunyi untuk data lama.
     */
    public function up(): void
    {
        try {
            app(LevelOtomatis::class)->terapkanKeSemua(diam: true);
        } catch (\Throwable $e) {
            // Gagal hitung ulang tidak boleh menahan migrasi skema lain; pengambilan berikutnya tetap menghitung ulang.
            logger()->warning('Hitung ulang skor EWS gagal: '.$e->getMessage());
        }
    }

    public function down(): void {}
};
