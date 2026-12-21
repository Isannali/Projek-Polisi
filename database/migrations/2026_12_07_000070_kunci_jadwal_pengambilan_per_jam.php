<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Pengambilan otomatis paling sering tiap 60 menit: interval menit (5/10/15) dan jangkar dari panel lama dibuang. */
return new class extends Migration
{
    public function up(): void
    {
        $nilai = json_decode((string) DB::table('pengaturan')->where('kunci', 'apify.jadwal')->value('nilai'), true);
        if (! is_array($nilai)) {
            return;
        }
        unset($nilai['jangkar']);
        if (isset($nilai['interval_menit'])) {
            $nilai['interval_menit'] = max(60, (int) $nilai['interval_menit']);
        }
        DB::table('pengaturan')->where('kunci', 'apify.jadwal')->update(['nilai' => json_encode($nilai)]);
    }

    public function down(): void
    {
        // Interval lama sengaja tidak dikembalikan.
    }
};
