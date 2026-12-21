<?php

namespace App\Services\Ingesti;

use App\Enums\Platform;
use App\Models\Isu;
use App\Models\KataKunci;
use App\Models\Mention;
use App\Models\Pengaturan;
use App\Models\SumberKonten;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/**
 * Naik kelas otomatis (usulan QC 15 Des 2026). Setelah putaran terjadwal, berita gratis sejam terakhir dihitung per tema
 * dengan satu kueri OR berisi semua kata tema. Tema yang jumlahnya sekian kali rata-rata jam yang sama di hari-hari
 * sebelumnya mengisi slot giliran putaran berikutnya (JadwalTema::pilih), jadi 12 kata per jam tetap. Hanya menghitung:
 * tidak ada berita yang disimpan atau dinilai. Ukuran kedua (QC 15 Des): postingan medsos sejam terakhir per tema dari data
 * yang sudah masuk, tanpa biaya; tema naik bila salah satu ukuran melonjak.
 */
class LonjakanTema
{
    public const KUNCI_NAIK = 'ews.ingest.tema.naik';

    /** Hitungan per jam disimpan di tabel pengaturan (QC 15 Des), bukan cache: syarat 3 hari tidak mulai dari nol saat cache dihapus atau pindah server. */
    public const KUNCI_HITUNG = 'tema_hitung';

    public const KUNCI_HITUNG_MEDSOS = 'tema_hitung_medsos';

    /** Kunci cache lama, dibaca sekali sebagai awal supaya hitungan yang sudah terkumpul tidak hilang saat rilis. */
    private const KUNCI_HITUNG_LAMA = 'ews.ingest.tema.hitung';

    private const JEDA_DETIK = 2;

    public function __construct(private readonly GoogleNewsSumberKonten $berita) {}

    /** Ukur semua tema dan simpan tema yang naik kelas untuk putaran berikutnya. */
    public function ukur(): ?string
    {
        $tema = KataKunci::query()->whereNotIn('kelompok', ['Sistem', 'khusus'])->whereNotNull('tema')->where('inti', false)
            ->orderBy('id')->get()->groupBy('tema');
        $jamIni = now()->format('Y-m-d-H');
        $batasLama = now()->subDays(8)->format('Y-m-d-H');
        $hitung = (array) (Pengaturan::find(self::KUNCI_HITUNG)?->nilai ?? Cache::get(self::KUNCI_HITUNG_LAMA, []));
        $medsos = (array) (Pengaturan::find(self::KUNCI_HITUNG_MEDSOS)?->nilai ?? []);
        foreach ($tema as $nama => $kata) {
            $medsos[$nama][$jamIni] = SumberKonten::query()->where('platform', '!=', Platform::MediaOnline->value)->where('created_at', '>=', now()->subHour())
                ->whereIn('id', Mention::query()->select('sumber_konten_id')->whereIn('isu_id', Isu::query()->select('id')->whereIn('kata_kunci_id', $kata->pluck('id'))))
                ->count();
        }

        foreach ($tema->keys()->values() as $urutan => $nama) {
            if ($urutan > 0) {
                Sleep::for(self::JEDA_DETIK)->seconds();
            }
            $kueri = $tema[$nama]->map(fn (KataKunci $k) => '"'.$k->kata.'"')->implode(' OR ');
            try {
                $hitung[$nama][$jamIni] = count($this->berita->cari($kueri.' when:1h', Platform::MediaOnline, now()->subHour()));
            } catch (\Throwable $galat) {
                // Google membatasi IP ini: sisa tema tidak ditembakkan, diukur lagi jam berikutnya.
                if ($galat->getCode() === 429) {
                    break;
                }
            }
        }

        $rapikan = fn (array $h) => array_map(fn (array $per) => array_filter($per, fn (string $kunci) => $kunci >= $batasLama, ARRAY_FILTER_USE_KEY),
            array_intersect_key($h, $tema->all()));
        $hitung = $rapikan($hitung);
        $medsos = $rapikan($medsos);
        Pengaturan::updateOrCreate(['kunci' => self::KUNCI_HITUNG], ['nilai' => $hitung]);
        Pengaturan::updateOrCreate(['kunci' => self::KUNCI_HITUNG_MEDSOS], ['nilai' => $medsos]);
        // Kedua ukuran dibandingkan bersama; lonjakan terbesar dari salah satunya yang menang.
        $gabung = [];
        foreach (['berita' => $hitung, 'medsos' => $medsos] as $jenis => $per) {
            foreach ($per as $nama => $isi) {
                $gabung[$jenis.'|'.$nama] = $isi;
            }
        }
        $naik = self::pilihNaik($gabung, $jamIni, (float) config('ews.sumber.naik_kelas.kali', 3),
            (int) config('ews.sumber.naik_kelas.min_berita', 5), (int) config('ews.sumber.naik_kelas.min_hari', 3));
        $naik = $naik === null ? null : explode('|', $naik, 2)[1];
        Cache::put(self::KUNCI_NAIK, $naik, now()->addMinutes(90));

        return $naik;
    }

    /**
     * Tema dengan lonjakan terbesar: jumlah jam ini paling sedikit $minBerita dan $kali rata-rata jam yang sama di hari
     * sebelumnya, dengan paling sedikit $minHari data pembanding. Null bila tidak ada.
     *
     * @param  array<string, array<string, int>>  $hitung  tema => ("Y-m-d-H" => jumlah berita)
     */
    public static function pilihNaik(array $hitung, string $jamIni, float $kali, int $minBerita, int $minHari): ?string
    {
        $jam = substr($jamIni, -2);
        $terbaik = null;
        $rasioTerbaik = 0.0;
        foreach ($hitung as $nama => $per) {
            $sekarang = $per[$jamIni] ?? null;
            $dulu = array_filter($per, fn (string $kunci) => $kunci !== $jamIni && substr($kunci, -2) === $jam, ARRAY_FILTER_USE_KEY);
            if ($sekarang === null || $sekarang < $minBerita || count($dulu) < $minHari) {
                continue;
            }
            $rasio = $sekarang / max(1, array_sum($dulu) / count($dulu));
            if ($rasio >= $kali && $rasio > $rasioTerbaik) {
                [$terbaik, $rasioTerbaik] = [(string) $nama, $rasio];
            }
        }

        return $terbaik;
    }
}
