<?php

namespace App\Services\Ews;

use App\Enums\LevelIsu;
use App\Models\AmbangLevel;
use Illuminate\Support\Collection;

/**
 * Skor Potensi Viral dari empat indikator (bobot keputusan 2 Desember 2026): narasi postingan 50%, komentar 30%,
 * interaksi 15% (kunci lama 'share'), tayangan 5%. Sejak 4 Desember 2026 tiap indikator mengukur besarnya, bukan hanya
 * porsi negatif: dengan satu postingan per alert, porsi hanya bisa 0 atau 1 sehingga skor selalu 0% atau 100%.
 * Itu bobot bawaan (config/ews.php); bobot dan ambang level bisa diubah di menu Parameter. Lima faktor lama sudah tidak dipakai.
 */
class SkorEws
{
    /** Ambang dibaca sekali per instance (scoped: per permintaan/job); dibuang lewat lupakan() saat diubah. */
    private ?array $ambang = null;

    public function lupakan(): void
    {
        $this->ambang = null;
    }

    /**
     * Skor Potensi Viral: Σ bobot × nilai indikator (0 sampai 1), 0–100. Indikator tanpa data (tayangan di platform
     * tanpa angka impresi) tidak dihitung dan bobotnya dibagi ke indikator lain (dicatat null supaya tampilan bisa menulis
     * "tanpa data"). Interaksi dan komentar yang nol dihitung nol (9 Des 2026).
     * Narasi = rata-rata kekuatan narasi negatif (skor sentimen -1 = 1/3, -2 = 2/3, -3 atau lebih = penuh; bukan negatif = 0).
     * Komentar memakai komentar yang sudah dibaca sentimennya bila ada; selain itu porsi jumlah komentar yang jatuh di
     * postingan negatif. Interaksi dan tayangan = jumlahnya di postingan negatif dibagi batas jangkauan Tinggi, paling banyak 1.
     *
     * @param  Collection<int, \App\Models\SumberKonten>  $sumber
     * @return array{skor: float, faktor: array{narasi: ?float, komentar: ?float, tayangan: ?float, share: ?float}, mentah: array<string, ?float>, jumlah_komentar: int, komentar_dari: string}
     */
    public function porsiNegatif(Collection $sumber, bool $pakaiKomentarTerbaca): array
    {
        $porsi = function (Collection $daftar, string $kolom): ?float {
            $total = (int) $daftar->sum($kolom);

            return $total > 0 ? (int) $daftar->where('sentimen', 'negatif')->sum($kolom) / $total : null;
        };
        $bersentimen = (int) $sumber->sum(fn ($s) => (int) $s->komentar_negatif + (int) $s->komentar_positif);
        $jumlahKomentar = (int) $sumber->sum('jumlah_komentar');

        [$komentar, $dari, $jumlah] = match (true) {
            $pakaiKomentarTerbaca && $bersentimen > 0 => [(int) $sumber->sum('komentar_negatif') / $bersentimen, 'komentar', $bersentimen],
            $jumlahKomentar > 0 => [$porsi($sumber, 'jumlah_komentar'), 'postingan', $jumlahKomentar],
            // Tanpa komentar = 0, bukan "tanpa data": kalau bobotnya dipindah ke narasi, berita tanpa pembaca berskor 100 (9 Des 2026).
            default => [0.0, 'kosong', 0],
        };
        $berlabel = $sumber->whereNotNull('sentimen');
        $kuat = fn ($s) => $s->sentimen === 'negatif' ? min(3, max(1, abs((float) $s->skor_sentimen))) / 3 : 0.0;
        $narasi = $berlabel->isEmpty() ? null : $berlabel->sum($kuat) / $berlabel->count();
        // Terhadap batas jangkauan Tinggi: 5.000 dari 10.000 interaksi = separuh nilai. Angka 0 dihitung 0; null hanya bila
        // tidak ada postingan yang angkanya tersedia (mis. tayangan di platform tanpa impresi).
        $capai = function (Collection $daftar, string $kolom, int $batas): ?float {
            return $daftar->isEmpty() ? null : min(1.0, (int) $daftar->where('sentimen', 'negatif')->sum($kolom) / max(1, $batas));
        };
        $faktor = ['narasi' => $narasi, 'komentar' => $komentar,
            'tayangan' => $capai($sumber->where('impresi_tersedia', true), 'impresi', (int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('tinggi_tayangan')),
            'share' => $capai($sumber, 'engagement', (int) $this->ambangAktif()['tinggi'])];

        return [
            'skor' => self::skorDari($faktor),
            'faktor' => array_map(fn (?float $c) => $c === null ? null : round($c, 4), $faktor),
            // Porsi sebelum dibulatkan, supaya skor dengan bobot lain (simulasi) persis sama dengan hitungan aslinya.
            'mentah' => $faktor,
            'jumlah_komentar' => $jumlah,
            'komentar_dari' => $dari,
        ];
    }

    /**
     * Skor 0–100 dari porsi negatif dengan bobot yang berlaku. Indikator tanpa data (mis. platform tanpa angka share)
     * tidak dihitung; bobot sisanya dibagi ulang.
     *
     * @param  array<string, ?float>  $faktor
     */
    public static function skorDari(array $faktor): float
    {
        $bobot = self::bobotEfektif($faktor);

        return round(100 * array_sum(array_map(fn (string $k) => $bobot[$k] * (float) $faktor[$k], array_keys($bobot))), 2);
    }

    /**
     * Bobot notulen yang dibagi ulang ke indikator yang punya data; jumlahnya 1 (atau 0 bila tidak ada data).
     *
     * @param  array<string, ?float>  $faktor
     * @return array<string, float>
     */
    public static function bobotEfektif(array $faktor): array
    {
        $bobot = self::bobot();
        $ada = array_sum(array_map(fn (string $k) => ($faktor[$k] ?? null) === null ? 0 : $bobot[$k], array_keys($bobot)));

        return array_map(fn (string $k) => $ada > 0 && ($faktor[$k] ?? null) !== null ? $bobot[$k] / $ada : 0.0, array_combine(array_keys($bobot), array_keys($bobot)));
    }

    /** Bobot yang berlaku (pecahan berjumlah 1): dari menu Parameter, atau bawaan config. @return array<string, float> */
    public static function bobot(): array
    {
        return app(\App\Services\Konfigurasi\ParameterService::class)->bobotSkor();
    }

    /**
     * Level dari engagement satu postingan. Kritis juga butuh sentimen negatif.
     */
    public function level(int $engagement, bool $negatif): LevelIsu
    {
        $ambang = $this->ambangAktif();

        if ($engagement >= $ambang['kritis'] && $negatif) {
            return LevelIsu::Kritis;
        }

        if ($engagement >= $ambang['tinggi']) {
            return LevelIsu::Tinggi;
        }

        if ($engagement >= $ambang['sedang']) {
            return LevelIsu::Sedang;
        }

        return LevelIsu::Rendah;
    }

    /**
     * Batas bawah engagement per level dari versi terbaru ambang_level; bila kosong, pakai config.
     *
     * @return array<string, int>
     */
    public function ambangAktif(): array
    {
        return $this->ambang ??= $this->bacaAmbang();
    }

    /** @return array<string, int> */
    private function bacaAmbang(): array
    {
        $versi = (int) AmbangLevel::max('versi');
        $ambang = AmbangLevel::where('versi', $versi)->pluck('batas_bawah', 'level')->map(fn ($batas) => (int) $batas);

        if ($ambang->isEmpty()) {
            return config('ews.ambang_engagement');
        }

        // Urutan tetap, supaya tampilan dan validasi tidak bergantung pada urutan baris.
        return collect(['rendah', 'sedang', 'tinggi', 'kritis'])->mapWithKeys(fn (string $level) => [$level => $ambang[$level]])->all();
    }
}
