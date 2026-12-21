<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Throwable;

class PengambilanLog extends Model
{
    protected $table = 'pengambilan_log';

    public $timestamps = false;

    protected $fillable = ['pemicu', 'status', 'mulai', 'selesai', 'baru', 'duplikat', 'isu', 'per_platform', 'galat'];

    protected function casts(): array
    {
        return ['mulai' => 'datetime', 'selesai' => 'datetime', 'per_platform' => 'array'];
    }

    /** Siklus tanpa satu pun run berhasil/gagal: hanya jatah yang menahan pengambilan. */
    public function hanyaKuota(): bool
    {
        $stat = $this->per_platform ?? [];

        return array_sum(array_column($stat, 'berhasil')) === 0
            && array_sum(array_column($stat, 'gagal')) === 0
            && array_sum(array_column($stat, 'dilewati_kuota')) > 0;
    }

    /** Id log siklus yang sedang dijalankan proses ini, untuk tanda hidupnya (PenarikanSegera::denyut). */
    public static ?int $berjalan = null;

    /**
     * Jalankan satu siklus dan catat hasilnya, termasuk bila siklusnya melempar galat.
     *
     * @param  Closure(): array{baru: int, duplikat: int, isu: int, per_platform: array<string, array<string, mixed>>}  $siklus
     */
    public static function catat(string $pemicu, Closure $siklus): array
    {
        $log = self::create(['pemicu' => $pemicu, 'status' => 'berjalan', 'mulai' => now()]);
        self::$berjalan = $log->id;

        try {
            $hasil = $siklus();
        } catch (Throwable $galat) {
            $log->update(['status' => 'gagal', 'selesai' => now(), 'galat' => Str::limit($galat->getMessage(), 480)]);

            throw $galat;
        } finally {
            self::$berjalan = null;
        }

        $berhasil = array_sum(array_column($hasil['per_platform'], 'berhasil'));
        $gagal = array_sum(array_column($hasil['per_platform'], 'gagal'));
        $dilewatiKuota = array_sum(array_column($hasil['per_platform'], 'dilewati_kuota'));

        $log->update([
            'status' => match (true) {
                $gagal === 0 && $berhasil > 0 && $dilewatiKuota === 0 => 'berhasil',
                $berhasil > 0 || ($gagal === 0 && $dilewatiKuota > 0) => 'sebagian',
                default => 'gagal',
            },
            'selesai' => now(),
        ] + $hasil);

        return $hasil;
    }
}
