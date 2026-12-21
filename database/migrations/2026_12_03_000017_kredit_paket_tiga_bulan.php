<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Paket kredit 3 bulan 211.630 kredit; batas per bulan sepertiganya (70.543 kredit, disimpan dalam rupiah: 100 per kredit).
return new class extends Migration
{
    public function up(): void
    {
        $periode = now()->format('Y-m');
        foreach (['param.kredit_paket' => 211630, 'param.apify_anggaran_bulanan_idr' => 70543 * 100] as $kunci => $nilai) {
            DB::table('pengaturan')->updateOrInsert(
                ['kunci' => $kunci],
                ['nilai' => json_encode(['v' => $nilai, 'periode' => $periode]), 'updated_at' => now(), 'created_at' => now()],
            );
        }
    }

    public function down(): void {}
};
