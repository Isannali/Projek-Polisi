<?php

use App\Services\Ews\LevelOtomatis;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Ambang tersimpan berisi skor 0–100. Versi baru berisi engagement ditambahkan supaya angka lama
     * tidak terbaca sebagai engagement. Versi lama tetap ada sebagai riwayat.
     */
    public function up(): void
    {
        $versi = (int) DB::table('ambang_level')->max('versi');

        if ($versi > 0) {
            foreach (['rendah' => 0, 'sedang' => 1000, 'tinggi' => 10000, 'kritis' => 100000] as $level => $batas) {
                DB::table('ambang_level')->insert([
                    'versi' => $versi + 1, 'level' => $level, 'batas_bawah' => $batas,
                    'berlaku_dari' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        // Level tersimpan mengikuti aturan baru begitu migrasi selesai.
        app(LevelOtomatis::class)->terapkanKeSemua();
    }

    public function down(): void
    {
        // Versi tambahan dibiarkan: menghapusnya dapat membuang ambang yang disimpan Super Admin.
    }
};
