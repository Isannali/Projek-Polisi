<?php

use App\Models\KataKunci;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Batas 12 kata kunci aktif. Bila produksi masih lebih dari 12 aktif, tiap kategori menyisakan satu
 * kata: yang paling banyak postingannya dalam 7 hari terakhir (seri: id terkecil). Sisanya dinonaktifkan
 * lewat model supaya riwayat tercatat. Tidak ada baris yang dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        $maks = (int) config('ews.kata_kunci_maks_aktif');
        if (KataKunci::where('aktif', true)->count() <= $maks) {
            return;
        }

        $mulai = now()->subDays((int) config('ews.kesehatan_kata.hari'));
        $post = DB::table('mention')->join('isu', 'isu.id', '=', 'mention.isu_id')
            ->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id')
            ->where('sumber_konten.diambil_pada', '>=', $mulai)
            ->groupBy('isu.kata_kunci_id')
            ->selectRaw('isu.kata_kunci_id as id, count(distinct sumber_konten.id) as jumlah')
            ->pluck('jumlah', 'id');

        $aktif = KataKunci::where('aktif', true)->orderBy('id')->get();
        $dipertahankan = [];
        foreach ($aktif->groupBy('topik') as $topik => $kelompok) {
            if (array_key_exists((string) $topik, config('kategori.topik', []))) {
                // sortBy stabil: seri jatuh ke id terkecil karena daftar sudah urut id.
                $dipertahankan[] = $kelompok->sortByDesc(fn ($k) => (int) ($post[$k->id] ?? 0))->first()->id;
            }
        }

        foreach ($aktif as $kata) {
            if (! in_array($kata->id, $dipertahankan, true)) {
                $kata->aktif = false;
                $kata->versi++;
                $kata->diubah_pada = now();
                $kata->save();
            }
        }
    }

    public function down(): void
    {
        // Sengaja kosong: kata yang dinonaktifkan tidak diaktifkan lagi otomatis (batas 12 akan menolaknya).
    }
};
