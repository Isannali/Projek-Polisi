<?php

namespace App\Services\Wilayah;

use App\Models\Satuan;
use Illuminate\Support\Collection;

/**
 * Menentukan satuan wilayah sebuah konten dari teks. Urutan kemenangan: nama satuan lengkap
 * ("polres grobogan"), nama daerah satuan di bawah Polda ("grobogan"), kabupaten atau kota dari
 * config/wilayah.php (diarahkan ke Polda), lalu nama daerah Polda ("jawa barat"). Wilayah dalam cakupan
 * pengambilan menang lebih dulu; di antara yang setara, satuan lebih rendah lalu sebutan lebih panjang menang. Tanpa kecocokan: null.
 */
class PenentuWilayah
{
    private const AWALAN = ['polrestabes', 'polresta', 'polres', 'polda', 'polsek', 'mabes polri', 'mabes'];

    private const JENIS_TEMPAT = 'kota|kabupaten|polres|polresta|polrestabes';

    private const PENANDA_TEMPAT = self::JENIS_TEMPAT.'|di|dari|warga|daerah|wilayah|asal';

    /** @var list<array{id: int, sebutan: string, tingkat: int, kedalaman: int, path: string}>|null */
    private ?array $daftar = null;

    /** @param  string|list<string>|null  $pathUtama  cakupan pengambilan: satuan di dalamnya menang atas sebutan di luar cakupan. */
    public function tentukan(string $teksBaku, string|array|null $pathUtama = null): ?int
    {
        $teks = preg_replace('/(?<![\p{L}])kab\.?\s+/u', 'kabupaten ', mb_strtolower($teksBaku));
        // Tagar satuan ditulis tanpa spasi (tanda # sudah dibuang normalisasi): "poldajateng" dibaca "polda jateng".
        // Grup atomik: "polresta bogor" tidak dipecah menjadi "polres ta".
        $teks = preg_replace('/(?<![\p{L}\p{N}])((?>polrestabes|polresta|polres|polda))(?=\p{L})/u', '$1 ', $teks);
        $cocok = array_filter($this->daftar(), fn (array $calon) => str_contains($teks, $calon['sebutan']) && $this->memuat($teks, $calon['sebutan']));
        $terbaik = null;

        foreach ($cocok as $calon) {
            // "maluku" di dalam "maluku utara" atau "kerinci" di dalam "pangkalan kerinci" bukan sebutan tersendiri.
            // Sebutan satu Polda ("surabaya" di dalam "kota surabaya") tetap dihitung.
            foreach ($cocok as $lain) {
                if ($lain['sebutan'] !== $calon['sebutan'] && str_contains($lain['sebutan'], $calon['sebutan'])
                    && ! str_starts_with($calon['path'], $lain['path']) && ! str_starts_with($lain['path'], $calon['path'])
                    && ! $this->memuat(str_replace($lain['sebutan'], ' ', $teks), $calon['sebutan'])) {
                    continue 2;
                }
            }

            // Wilayah dalam cakupan menang lebih dulu: "tawuran Manggarai, Jakarta Selatan" bukan milik NTT.
            $dalamCakupan = (int) collect((array) $pathUtama)->contains(fn (string $path) => str_starts_with($calon['path'], $path));
            $nilai = [$dalamCakupan, $calon['tingkat'], $calon['kedalaman'], mb_strlen($calon['sebutan'])];

            if ($terbaik === null || $nilai > $terbaik['nilai']) {
                $terbaik = ['id' => $calon['id'], 'nilai' => $nilai];
            }
        }

        return $terbaik['id'] ?? null;
    }

    /**
     * Pilihan wilayah untuk autonomus: semua Polda, ditambah satuan di bawahnya (Polda mana pun) yang daerahnya disebut teks.
     * Tanpa saringan ini ratusan Polres ikut terkirim di setiap panggilan.
     *
     * @param  Collection<array-key, Satuan>  $satuan  butuh kode, nama, jenis, path
     * @return array<string, string> kode => nama
     */
    public function pilihanAi(Collection $satuan, string $teks): array
    {
        $teks = mb_strtolower($teks);

        return $satuan->filter(function (Satuan $s) use ($teks) {
            if ($s->jenis === 'polda') {
                return true;
            }
            // "Polres Metro Bekasi" dan "Polresta Bogor Kota" cukup disebut "bekasi" atau "bogor".
            $daerah = preg_replace('/^metro | kota$/', '', $this->daerah($s->nama));

            return $daerah !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($daerah, '/').'(?![\p{L}\p{N}])/u', $teks) === 1;
        })->pluck('nama', 'kode')->all();
    }

    private function daerah(string $nama): string
    {
        return trim(str_replace(self::AWALAN, '', mb_strtolower($nama)));
    }

    /** Mabes tidak dipakai sebagai wilayah: cakupannya sudah mencakup semua. */
    private function daftar(): array
    {
        if ($this->daftar !== null) {
            return $this->daftar;
        }

        $satuan = Satuan::query()->where('aktif', true)->whereNotIn('jenis', ['mabes', Satuan::INSTANSI])->get();
        $daftar = [];
        // Nama Polres yang dipakai dua satuan (Polres Banjar) tidak ditebak.
        $ganda = $satuan->whereIn('jenis', ['polres', 'polresta', 'polrestabes'])
            ->countBy(fn ($s) => mb_strtolower($s->nama))->filter(fn (int $jumlah) => $jumlah > 1);
        // "Polres Gorontalo" bernama sama dengan provinsinya: sebutan "gorontalo" saja tetap milik Polda.
        $daerahPolda = $satuan->where('jenis', 'polda')->mapWithKeys(fn ($s) => [$this->daerah($s->nama) => true]);
        // Daerah yang dipakai dua Polres (Bandung, Semarang) juga tidak ditebak: sebutan itu saja jatuh ke Polda.
        $daerahGanda = $satuan->whereIn('jenis', ['polres', 'polresta', 'polrestabes'])
            ->countBy(fn ($s) => $this->daerah($s->nama))->filter(fn (int $jumlah) => $jumlah > 1);

        foreach ($satuan as $s) {
            $nama = mb_strtolower($s->nama);
            if ($ganda->has($nama)) {
                continue;
            }
            $daerah = $this->daerah($nama);
            $kedalaman = substr_count($s->path, '/') - 1;
            $daftar[] = ['id' => $s->id, 'sebutan' => $nama, 'tingkat' => 4, 'kedalaman' => $kedalaman, 'path' => $s->path];

            if ($daerah !== $nama && $daerah !== '' && ($s->jenis === 'polda' || (! $daerahPolda->has($daerah) && ! $daerahGanda->has($daerah)))) {
                $daftar[] = ['id' => $s->id, 'sebutan' => $daerah, 'tingkat' => $s->jenis === 'polda' ? 1 : 3, 'kedalaman' => $kedalaman, 'path' => $s->path];
            }
        }

        $polda = $satuan->where('jenis', 'polda')->keyBy('kode');

        foreach ($this->sebutanKabupatenKota() as $sebutan => $kode) {
            if (isset($polda[$kode])) {
                $daftar[] = ['id' => $polda[$kode]->id, 'sebutan' => $sebutan, 'tingkat' => 2, 'kedalaman' => 0, 'path' => $polda[$kode]->path];
            }
        }

        return $this->daftar = $daftar;
    }

    /**
     * Sebutan => kode Polda. Nama yang dimiliki daerah di dua Polda (misalnya "tangerang") hanya
     * dikenali bila ditulis lengkap dengan "kota" atau "kabupaten".
     *
     * @return array<string, string>
     */
    private function sebutanKabupatenKota(): array
    {
        $pemilik = [];

        foreach (config('wilayah.kabupaten_kota') as $kode => $daerah) {
            foreach ($daerah as $nama) {
                $nama = mb_strtolower($nama);
                $polos = str_starts_with($nama, 'kota ') ? mb_substr($nama, 5) : $nama;
                $lengkap = $polos === $nama ? 'kabupaten '.$nama : $nama;

                $pemilik[$polos][$kode] = true;
                $pemilik[$lengkap][$kode] = true;
            }
        }

        foreach (config('wilayah.sebutan') as $kode => $daftar) {
            foreach ($daftar as $nama) {
                $pemilik[$nama][$kode] = true;
            }
        }

        return array_map(fn (array $kode) => array_key_first($kode), array_filter($pemilik, fn (array $kode) => count($kode) === 1));
    }

    private function memuat(string $teks, string $kata): bool
    {
        $penanda = match (true) {
            in_array($kata, config('wilayah.perlu_jenis'), true) => '(?:'.self::JENIS_TEMPAT.')\s+',
            in_array($kata, config('wilayah.perlu_penanda'), true) => '(?:'.self::PENANDA_TEMPAT.')\s+',
            default => '',
        };

        return (bool) preg_match('/(?<![\p{L}\p{N}])'.$penanda.preg_quote($kata, '/').'(?![\p{L}\p{N}])/u', $teks);
    }
}
