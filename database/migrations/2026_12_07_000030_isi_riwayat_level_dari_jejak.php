<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Hitung ulang massal lewat migrasi (mode diam, 3–4 Desember 2026) mengubah level tanpa menulis riwayat, jadi
 * "Riwayat perubahan" bolong (mis. Sedang ke Kritis tidak tampil). Perubahannya tercatat di jejak isu_level_log;
 * di sini tiap pergantian level di jejak yang belum punya baris riwayat (selisih waktu lebih dari 2 menit) ditambahkan
 * dengan waktu aslinya. Aman dijalankan ulang.
 */
return new class extends Migration
{
    private const ALASAN = 'Dihitung ulang oleh sistem setelah aturan level diperbarui.';

    public function up(): void
    {
        // Jejak baru ada sejak 4 Desember; level sebelum titik pertamanya diambil dari riwayat terakhir yang tercatat sebelum titik
        // itu. Riwayat di detik yang sama ditulis sesudah titik itu (event updated), jadi tidak dipakai.
        $riwayat = DB::table('isu_level_riwayat')->orderBy('dicatat_pada')->orderBy('id')->get(['isu_id', 'ke', 'dicatat_pada'])->groupBy('isu_id');
        $terakhir = [];
        $pergantian = [];
        foreach (DB::table('isu_level_log')->orderBy('isu_id')->orderBy('pada')->orderBy('id')->select(['isu_id', 'level', 'pada'])->cursor() as $baris) {
            if (! array_key_exists($baris->isu_id, $terakhir)) {
                $terakhir[$baris->isu_id] = ($riwayat[$baris->isu_id] ?? collect())
                    ->filter(fn ($r) => Carbon::parse($r->dicatat_pada)->lt(Carbon::parse($baris->pada)))->last()?->ke;
            }
            $sebelum = $terakhir[$baris->isu_id];
            if ($sebelum !== null && $sebelum !== $baris->level) {
                $pergantian[] = ['isu_id' => $baris->isu_id, 'dari' => $sebelum, 'ke' => $baris->level, 'pada' => Carbon::parse($baris->pada)];
            }
            $terakhir[$baris->isu_id] = $baris->level;
        }

        foreach (array_chunk($pergantian, 500) as $potongan) {
            $ada = DB::table('isu_level_riwayat')->whereIn('isu_id', array_unique(array_column($potongan, 'isu_id')))
                ->get(['isu_id', 'dari', 'ke', 'dicatat_pada'])->groupBy('isu_id');
            $baru = [];
            foreach ($potongan as $p) {
                $tercatat = ($ada[$p['isu_id']] ?? collect())->contains(fn ($r) => $r->dari === $p['dari'] && $r->ke === $p['ke']
                    && abs(Carbon::parse($r->dicatat_pada)->diffInSeconds($p['pada'], false)) <= 120);
                if (! $tercatat) {
                    $baru[] = ['isu_id' => $p['isu_id'], 'dari' => $p['dari'], 'ke' => $p['ke'], 'alasan' => self::ALASAN, 'dicatat_pada' => $p['pada']];
                }
            }
            if ($baru !== []) {
                DB::table('isu_level_riwayat')->insert($baru);
            }
        }
    }

    public function down(): void
    {
        DB::table('isu_level_riwayat')->where('alasan', self::ALASAN)->delete();
    }
};
