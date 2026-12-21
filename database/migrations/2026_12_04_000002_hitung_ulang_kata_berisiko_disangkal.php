<?php

use App\Services\Ews\LevelOtomatis;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Kata berisiko yang disangkal ("tidak ada korban jiwa") tidak lagi menaikkan level ke Tinggi. Alert lama di semua Polda
     * dihitung ulang sekali tanpa notifikasi, supaya yang terlanjur Tinggi karena kalimat penyangkalan ikut turun.
     */
    public function up(): void
    {
        try {
            app(LevelOtomatis::class)->terapkanKeSemua(diam: true);
        } catch (\Throwable $e) {
            // Gagal hitung ulang tidak boleh menahan migrasi skema lain; pengambilan berikutnya tetap menghitung ulang.
            logger()->warning('Hitung ulang kata berisiko gagal: '.$e->getMessage());
        }
    }

    public function down(): void {}
};
