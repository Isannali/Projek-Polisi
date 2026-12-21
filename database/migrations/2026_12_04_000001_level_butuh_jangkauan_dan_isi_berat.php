<?php

use App\Services\Ews\LevelOtomatis;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Keputusan 4 Desember 2026: Tinggi dan Kritis butuh jangkauan nyata, Kritis butuh isi berat. Level tersimpan
     * dihitung ulang saat deploy, tanpa notifikasi (kebanyakan alert turun level).
     */
    public function up(): void
    {
        app(LevelOtomatis::class)->terapkanKeSemua(true);
    }

    public function down(): void
    {
        // Level mengikuti rumus yang berlaku; tidak ada yang dikembalikan.
    }
};
