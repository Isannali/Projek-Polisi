<?php

namespace App\Services\Ingesti;

use Illuminate\Support\Facades\Log;

/**
 * Penyaring sentimen cepat sebelum autonomus: CNN teks tingkat bait, dihitung di PHP dari resources/model/sentimen-cnn.bin
 * (dibuat output/cnn-teks/ekspor_php.py; hasilnya sama dengan model asli). Hanya menilai sentimen: topik, wilayah, ringkasan,
 * dan skor -3 tetap dari autonomus. Gagal memuat atau menghitung = null, dan alur berjalan seperti tanpa penyaring.
 */
class SentimenCnn
{
    /** 256 nilai bait + 1 padding. */
    private const BAIT = 257;

    /** @var array{meta: array, w: array<int, float>}|false|null false = berkas model tidak ada atau rusak */
    private static array|false|null $model = null;

    /** @return array{label: string, peluang: float, yakin: bool}|null */
    public function nilai(string $teks): ?array
    {
        if (! config('ews.cnn_teks.aktif')) {
            return null;
        }
        try {
            $model = $this->model();
            $bersih = $model === null ? '' : self::bersihkan($teks, (int) $model['meta']['maks_byte']);
            if ($bersih === '') {
                return null;
            }
            $peluang = self::peluang($model, $bersih);
            $i = (int) array_search(max($peluang), $peluang, true);

            return ['label' => $model['meta']['label'][$i], 'peluang' => round($peluang[$i], 4), 'yakin' => $peluang[$i] >= $model['meta']['ambang_t']];
        } catch (\Throwable $galat) {
            // Hanya jenis galat yang dicatat; isi konten tidak masuk log.
            Log::warning('Penyaring sentimen gagal: '.class_basename($galat));

            return null;
        }
    }

    /** Boleh menggantikan autonomus: sakelar menyala dan definisi sentimen masih sama dengan saat model dilatih. */
    public function bolehMemutuskan(): bool
    {
        return (bool) config('ews.cnn_teks.memutuskan') && ($this->model()['meta']['definisi_sha256'] ?? null) === KlasifikasiAi::sidikDefinisi();
    }

    /** Pembersihan yang sama dengan saat melatih (teks_model di output/cnn-teks/umum.py); beda sedikit saja mengubah masukan model. */
    public static function bersihkan(string $teks, int $maksByte): string
    {
        $t = preg_replace('~https?://\S+|www\.\S+~iu', '', $teks) ?? '';
        $t = mb_strtolower(trim(preg_replace('~[\s\x1c-\x1f]+~u', ' ', $t) ?? '', ' '));

        // mb_strcut memotong di batas huruf, seperti decode(errors='ignore') di Python.
        return trim(mb_strcut($t, 0, $maksByte, 'UTF-8'), ' ');
    }

    /**
     * Peluang urut label. Berkas .bin, per lebar konvolusi: bias[filter], lalu tabel[geser][bait][filter] (embedding x bobot,
     * sudah dikalikan saat ekspor); terakhir lapis keluaran bobot[label][fitur] dan bias[label].
     *
     * @param  array{meta: array, w: array<int, float>}  $model
     * @return list<float>
     */
    public static function peluang(array $model, string $bersih): array
    {
        ['meta' => $meta, 'w' => $w] = $model;
        $filter = (int) $meta['filter'];
        $bait = array_values(unpack('C*', $bersih));
        $n = count($bait);
        $fitur = [];
        $o = 1; // unpack() berindeks mulai 1
        foreach ($meta['lebar'] as $k) {
            $tabel = $o + $filter;
            $puncak = array_fill(0, $filter, 0.0); // mulai dari 0 = ReLU
            // Model selalu melihat maks_byte posisi: jendela ke-$n seluruhnya padding dan mewakili semua jendela sesudahnya.
            for ($p = min($n, $meta['maks_byte'] - $k); $p >= 0; $p--) {
                $baris = [];
                for ($j = 0; $j < $k; $j++) {
                    $baris[] = $tabel + ($j * self::BAIT + ($p + $j < $n ? $bait[$p + $j] + 1 : 0)) * $filter;
                }
                for ($f = 0; $f < $filter; $f++) {
                    $v = $w[$o + $f];
                    foreach ($baris as $b) {
                        $v += $w[$b + $f];
                    }
                    if ($v > $puncak[$f]) {
                        $puncak[$f] = $v;
                    }
                }
            }
            array_push($fitur, ...$puncak);
            $o = $tabel + $k * self::BAIT * $filter;
        }

        $jumlah = count($fitur);
        $kelas = count($meta['label']);
        $logit = [];
        for ($c = 0; $c < $kelas; $c++) {
            $z = $w[$o + $kelas * $jumlah + $c];
            foreach ($fitur as $i => $x) {
                $z += $w[$o + $c * $jumlah + $i] * $x;
            }
            $logit[] = $z;
        }
        $puncak = max($logit);
        $e = array_map(fn (float $z) => exp($z - $puncak), $logit);
        $total = array_sum($e);

        return array_map(fn (float $x) => $x / $total, $e);
    }

    /** @return array{meta: array, w: array<int, float>}|null */
    private function model(): ?array
    {
        if (self::$model === null) {
            $dasar = resource_path('model/sentimen-cnn');
            $meta = is_file($dasar.'.json') ? json_decode((string) file_get_contents($dasar.'.json'), true) : null;
            $w = is_array($meta) && is_file($dasar.'.bin') ? unpack('g*', (string) file_get_contents($dasar.'.bin')) : [];
            self::$model = is_array($meta) && count($w) === ($meta['jumlah_angka'] ?? -1) ? ['meta' => $meta, 'w' => $w] : false;
        }

        return self::$model ?: null;
    }
}
