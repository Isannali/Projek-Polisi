<?php

namespace Database\Seeders;

use App\Models\KataKunci;
use Illuminate\Database\Seeder;

/**
 * Kata kunci bawaan: satu kata aktif per kategori (maksimal 12), sisanya nonaktif sampai Super Admin
 * mengaktifkannya (menambah biaya layanan).
 */
class KataKunciSeeder extends Seeder
{
    /**
     * Dua belas kategori sesuai slide "12 Keyword Lanjutan" (label dan jenisnya di config/kategori.php). Kata pertama tiap
     * kategori yang aktif; kata pertama dipilih yang spesifik, bukan kata umum seperti "anak". "kekerasan" hanya di
     * pelanggaran_personel karena satu kata satu baris. Dipakai juga oleh migrasi kategori untuk data produksi.
     *
     * @var array<string, list<string>>
     */
    public const UTAMA = [
        'kinerja_kelembagaan' => ['polri', 'polda', 'polres', 'polsek', 'kapolda', 'kapolres', 'kinerja polisi'],
        'pelayanan_publik' => ['pelayanan polisi', 'laporan polisi', 'aduan masyarakat', 'spkt'],
        'kejahatan_jalanan' => ['begal', 'curanmor', 'tawuran', 'premanisme', 'geng motor'],
        'lalu_lintas' => ['kecelakaan', 'tilang', 'razia', 'macet', 'parkir liar', 'knalpot brong'],
        'pelanggaran_personel' => ['oknum polisi', 'pungli', 'arogan', 'kekerasan', 'pelanggaran disiplin'],
        'apresiasi_masyarakat' => ['terima kasih polisi', 'polisi sigap', 'polisi humanis', 'polisi membantu'],
        'bencana_darurat' => ['banjir', 'tanah longsor', 'gempa', 'karhutla', 'evakuasi'],
        'isu_sosial' => ['kdrt', 'anak', 'perempuan', 'ppa', 'disabilitas'],
        'ekonomi_ketenagakerjaan' => ['phk', 'demo buruh', 'industrial', 'upah', 'ketenagakerjaan'],
        'lingkungan_infrastruktur' => ['limbah', 'pencemaran', 'tambang', 'pltu', 'proyek', 'lingkungan'],
        'narkoba_miras' => ['narkoba', 'sabu', 'ganja', 'miras', 'peredaran', 'rehab'],
        'kegiatan_event' => ['konser', 'event', 'keramaian', 'pengamanan', 'wisata'],
    ];

    public function run(): void
    {
        $this->terapkanUtama();
    }

    /**
     * Batas 12 kata aktif: hanya kata PERTAMA tiap kategori yang dibuat aktif, sisanya nonaktif.
     * Kata lama hanya dipindah topiknya (aktif tidak disentuh, versi naik seperti pada ubahKataKunci). Aman diulang.
     */
    public function terapkanUtama(): void
    {
        foreach (self::UTAMA as $topik => $katas) {
            foreach ($katas as $urutan => $kata) {
                $baris = KataKunci::firstOrNew(['kelompok' => 'utama', 'kata' => $kata]);
                if (! $baris->exists) {
                    $baris->fill(['aktif' => $urutan === 0, 'versi' => 1]);
                } elseif ($baris->topik !== $topik) {
                    $baris->versi++;
                }
                $baris->topik = $topik;
                if (! $baris->exists || $baris->isDirty()) {
                    $baris->save();
                }
            }
        }
    }
}
