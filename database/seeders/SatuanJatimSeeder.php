<?php

namespace Database\Seeders;

use App\Models\Satuan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Satuan Polres dan Polresta Jawa Timur di bawah Polda Jawa Timur, dari config/akun_resmi.php.
 * Idempoten: satuan yang sudah ada (berdasarkan nama di bawah Polda) dilewati.
 * Jalankan manual: php artisan db:seed --class=SatuanJatimSeeder
 */
class SatuanJatimSeeder extends Seeder
{
    public function run(): void
    {
        $polda = Satuan::query()->where('kode', 'JATIM')->first();

        if ($polda === null) {
            throw new RuntimeException('Polda Jawa Timur (kode JATIM) belum ada. Jalankan DatabaseSeeder dulu.');
        }

        foreach ((array) config('akun_resmi.satuan', []) as $baris) {
            $nama = (string) $baris['nama'];

            // Config memuat semua Polda; hanya jajaran Jatim yang dibuat. Polda Jawa Timur sudah dibuat DatabaseSeeder.
            if (($baris['polda'] ?? null) !== 'JATIM' || str_starts_with($nama, 'Polda ')) {
                continue;
            }

            $ada = Satuan::query()->where('parent_id', $polda->id)->where('nama', $nama)->first();

            if ($ada !== null) {
                continue;
            }

            $satuan = Satuan::query()->create([
                'jenis' => self::jenis($nama),
                'nama' => $nama,
                'kode' => $this->kodeUnik($nama),
                'parent_id' => $polda->id,
                'path' => '',
                'aktif' => true,
            ]);

            $satuan->update(['path' => Satuan::pathUntuk($polda, $satuan->id)]);
        }

        $this->call([MasterSatuanSeeder::class, AkunMedsosSatuanSeeder::class]);
    }

    public static function jenis(string $nama): string
    {
        return match (true) {
            str_starts_with($nama, 'Polrestabes') => 'polrestabes',
            str_starts_with($nama, 'Polresta ') => 'polresta',
            default => 'polres',
        };
    }

    /**
     * Kode dari nama, ditambah angka bila bentrok dengan kode yang sudah ada.
     */
    private function kodeUnik(string $nama): string
    {
        $dasar = Str::upper(Str::slug($nama, '-'));
        $kode = substr($dasar, 0, 20);
        $urut = 2;

        while (Satuan::query()->where('kode', $kode)->exists()) {
            $akhiran = '-'.$urut++;
            $kode = substr($dasar, 0, 20 - strlen($akhiran)).$akhiran;
        }

        return $kode;
    }
}
