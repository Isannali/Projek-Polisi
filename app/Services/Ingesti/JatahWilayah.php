<?php

namespace App\Services\Ingesti;

use App\Models\Satuan;
use App\Services\Konfigurasi\ParameterService;
use Illuminate\Support\Facades\Cache;

/**
 * Jatah postingan baru per wilayah di siklus terjadwal (keputusan 7 Des 2026, pilihan B): total harian =
 * "Postingan baru per jam" x 24, Mabes (tanpa wilayah) mendapat porsi config ews.jatah_wilayah.mabes, sisanya dibagi
 * rata ke Polda di Master data. Jatah berjalan sepanjang hari (WIB): sampai jam ini paling banyak harian x (jam + 1) / 24,
 * jadi jam sepi tidak menghanguskan jatah. Postingan negatif dan mention akun resmi selalu disimpan; yang lain dilewati
 * hanya bila wilayahnya dan total nasional sama-sama sudah di atas laju. Tidak ada angka jatah yang ditampilkan.
 */
class JatahWilayah
{
    private const NASIONAL = 'NASIONAL';

    private const MABES = 'MABES';

    /** Hanya siklus terjadwal yang menyalakan ini; Scrap Now dan tarik data lampau tidak dijatah. */
    public static bool $aktif = false;

    /** @var array<int, string> satuan id => kode Polda atau MABES */
    private array $wadah = [];

    private ?array $polda = null;

    public function __construct(private readonly ParameterService $parameter) {}

    /** Jalankan $kerja dengan jatah menyala. */
    public static function dalam(callable $kerja): mixed
    {
        self::$aktif = true;
        try {
            return $kerja();
        } finally {
            self::$aktif = false;
        }
    }

    public function lewati(?int $wilayah, bool $penting): bool
    {
        if (! self::$aktif || $penting) {
            return false;
        }
        $total = max(1, (int) $this->parameter->nilai('ews_baru_per_jam')) * 24;
        $mabes = $total * (float) config('ews.jatah_wilayah.mabes', 0.1);
        $wadah = $this->wadah($wilayah);
        $harian = $wadah === self::MABES ? $mabes : ($total - $mabes) / max(1, count($this->polda()));

        return $this->terpakai($wadah) >= $this->laju($harian) && $this->terpakai(self::NASIONAL) >= $this->laju($total);
    }

    /** Hitung satu postingan baru yang tersimpan, termasuk yang negatif dan mention, supaya jumlah wadah sama dengan total. */
    public function catat(?int $wilayah): void
    {
        if (! self::$aktif) {
            return;
        }
        $toko = Cache::store('database');
        foreach ([$this->wadah($wilayah), self::NASIONAL] as $wadah) {
            $toko->add($this->kunci($wadah), 0, now()->addDays(2));
            $toko->increment($this->kunci($wadah));
        }
    }

    /**
     * Postingan yang dilewati diingat supaya siklus berikutnya tidak membayar penilaian autonomusnya lagi.
     * shortcut: yang dilewati tidak dicoba lagi selama 48 jam walau jatahnya kemudian longgar; lupakan per hari bila perlu.
     */
    public function pernahDilewati(string $hash): bool
    {
        return self::$aktif && Cache::store('database')->has('ews.jatah.lewat.'.$hash);
    }

    public function ingatDilewati(string $hash): void
    {
        Cache::store('database')->put('ews.jatah.lewat.'.$hash, true, now()->addHours(48));
    }

    private function laju(float $harian): float
    {
        return ceil($harian * (now('Asia/Jakarta')->hour + 1) / 24);
    }

    private function terpakai(string $wadah): int
    {
        return (int) Cache::store('database')->get($this->kunci($wadah), 0);
    }

    private function kunci(string $wadah): string
    {
        return 'ews.jatah.'.now('Asia/Jakarta')->toDateString().'.'.$wadah;
    }

    private function wadah(?int $wilayah): string
    {
        if ($wilayah === null) {
            return self::MABES;
        }
        if (! isset($this->wadah[$wilayah])) {
            $path = (string) Satuan::query()->whereKey($wilayah)->value('path');
            $kode = $path === '' ? false : collect($this->polda())->search(fn (string $p) => str_starts_with($path, $p));
            $this->wadah[$wilayah] = $kode === false ? self::MABES : (string) $kode;
        }

        return $this->wadah[$wilayah];
    }

    /** @return array<string, string> kode Polda => path */
    private function polda(): array
    {
        return $this->polda ??= Satuan::query()->where('jenis', 'polda')->where('aktif', true)->pluck('path', 'kode')->filter()->all();
    }
}
