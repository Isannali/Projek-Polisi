<?php

use App\Models\KataKunci;
use App\Models\Pengaturan;
use App\Support\Kategori;
use Database\Seeders\KataKunciSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dua belas kategori diganti sesuai slide "12 Keyword Lanjutan". Kode lama di kata kunci dan postingan dipindah ke kode baru
 * supaya data lama ikut berlabel kategori baru. Lalu satu kata aktif per kategori (kata pertama di seeder); kata aktif lain,
 * termasuk yang diketik admin, dinonaktifkan lewat model supaya riwayat tercatat. Tidak ada baris yang dihapus.
 */
return new class extends Migration
{
    /** Kode lama (daftar spreadsheet) => kode baru (slide). */
    private const LAMA = [
        'polri_kinerja' => 'kinerja_kelembagaan',
        'laporan_keluhan' => 'pelayanan_publik',
        'kamtibmas' => 'kejahatan_jalanan',
        'balap_liar' => 'kejahatan_jalanan',
        'kerusuhan' => 'kejahatan_jalanan',
        'kritik_pelanggaran' => 'pelanggaran_personel',
        'pungli' => 'pelanggaran_personel',
        'penegakan_hukum' => 'pelanggaran_personel',
        'apresiasi' => 'apresiasi_masyarakat',
        'perundungan' => 'isu_sosial',
    ];

    public function up(): void
    {
        // Satu UPDATE per tabel: sumber_konten bisa besar dan kolom topik tidak berindeks.
        $kasus = 'case topik '.str_repeat('when ? then ? ', count(self::LAMA)).'end';
        $pasangan = collect(self::LAMA)->flatMap(fn ($baru, $lama) => [$lama, $baru])->values()->all();
        $tanda = implode(',', array_fill(0, count(self::LAMA), '?'));
        DB::update("update sumber_konten set topik = {$kasus} where topik in ({$tanda})", [...$pasangan, ...array_keys(self::LAMA)]);
        DB::update("update kata_kunci set topik = {$kasus}, versi = versi + 1 where topik in ({$tanda})", [...$pasangan, ...array_keys(self::LAMA)]);

        // Timpaan label dari admin yang berkunci kode lama tidak berlaku lagi.
        if ($timpaan = Pengaturan::find(Kategori::KUNCI)) {
            $timpaan->nilai = array_intersect_key((array) $timpaan->nilai, config('kategori.topik'));
            $timpaan->save();
            Kategori::lupakan();
        }

        if (! DB::table('kata_kunci')->where('kelompok', 'utama')->exists()) {
            return; // basis data kosong: seeder yang mengisinya
        }

        $pilihan = array_map(fn (array $katas) => $katas[0], KataKunciSeeder::UTAMA);
        // Nonaktifkan dulu supaya batas 12 tidak menolak kata pilihan yang diaktifkan sesudahnya.
        foreach (KataKunci::where('aktif', true)->get() as $kata) {
            if ($kata->kelompok !== 'utama' || ! in_array($kata->kata, $pilihan, true)) {
                $this->setel($kata, false);
            }
        }
        (new KataKunciSeeder)->terapkanUtama();
        foreach (KataKunci::where('kelompok', 'utama')->whereIn('kata', $pilihan)->where('aktif', false)->get() as $kata) {
            $this->setel($kata, true);
        }
    }

    public function down(): void
    {
        // Sengaja kosong: kode lama tidak lagi punya label, dan kata yang dinonaktifkan tidak diaktifkan lagi otomatis.
    }

    private function setel(KataKunci $kata, bool $aktif): void
    {
        $kata->aktif = $aktif;
        $kata->versi++;
        $kata->diubah_pada = now();
        $kata->save();
    }
};
