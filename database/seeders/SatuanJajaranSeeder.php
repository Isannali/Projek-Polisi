<?php

namespace Database\Seeders;

use App\Models\Satuan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Polres/Polresta/Polrestabes di luar Jawa Timur dari database/data/satuan_polres.php.
 * Hanya menambah: satuan yang namanya sudah ada di bawah Polda-nya dilewati, baris lama tidak diubah.
 * Koordinat, alamat, dan telepon dibiarkan kosong.
 * Jalankan manual: php artisan db:seed --class=SatuanJajaranSeeder
 */
class SatuanJajaranSeeder extends Seeder
{
    public function run(): void
    {
        // Database baru (atau `migrate --pretend`) belum punya Mabes: tidak ada induk, tidak ada yang dikerjakan.
        if (! Satuan::query()->where('kode', 'MABES')->where('jenis', 'mabes')->exists()) {
            return;
        }

        $dibuat = DB::transaction(function (): int {
            (new SatuanPoldaSeeder)->run();

            $kodeAda = Satuan::query()->pluck('kode')->flip()->all();
            $jumlah = 0;

            foreach (require database_path('data/satuan_polres.php') as $kodePolda => $data) {
                $polda = Satuan::query()->where('jenis', 'polda')
                    ->where(fn ($q) => $q->where('kode', $kodePolda)->orWhere('nama', $data['nama']))
                    ->first()
                    ?? throw new RuntimeException("{$data['nama']} (kode {$kodePolda}) tidak ditemukan; samakan kode atau namanya di Master Data.");

                $namaAda = Satuan::query()->denganTurunan($polda)->pluck('nama')
                    ->map(fn (string $nama) => mb_strtolower(trim($nama)))->flip();

                $baru = [];
                foreach ($data['satuan'] as $baris) {
                    if ($namaAda->has(mb_strtolower($baris['nama']))) {
                        continue;
                    }

                    $kode = $baris['kode'];
                    for ($urut = 2; isset($kodeAda[$kode]); $urut++) {
                        $kode = substr($baris['kode'], 0, 20 - strlen("-{$urut}"))."-{$urut}";
                    }
                    $kodeAda[$kode] = true;

                    $baru[] = [
                        'jenis' => SatuanJatimSeeder::jenis($baris['nama']), 'nama' => $baris['nama'], 'kode' => $kode,
                        'parent_id' => $polda->id, 'path' => '', 'aktif' => true,
                        'created_at' => now(), 'updated_at' => now(),
                    ];
                }

                if ($baru === []) {
                    continue;
                }

                // Sekali sisip dan sekali isi path per Polda: database produksi jauh dari runner.
                Satuan::query()->insert($baru);
                DB::update(
                    "update satuan set path = cast(? as text) || id || '/' where parent_id = ? and path = ''",
                    [$polda->path, $polda->id],
                );
                $jumlah += count($baru);
            }

            return $jumlah;
        });

        $this->command?->info("SatuanJajaranSeeder: {$dibuat} satuan ditambahkan.");
    }
}
