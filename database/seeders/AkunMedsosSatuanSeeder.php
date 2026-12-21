<?php

namespace Database\Seeders;

use App\Models\AkunMedsosSatuan;
use App\Models\Satuan;
use App\Services\Ingesti\AkunResmi;
use Illuminate\Database\Seeder;

/**
 * Mengimpor config/akun_resmi.php ke akun_medsos_satuan. Idempoten: akun yang sudah ada (platform + handle) dilewati,
 * jadi isian admin tidak ditimpa. Baris config yang tidak cocok dengan satuan dihitung di $tidakCocok.
 */
class AkunMedsosSatuanSeeder extends Seeder
{
    public int $tidakCocok = 0;

    public function run(): void
    {
        $this->tidakCocok = 0;
        $poldaSatuan = Satuan::query()->where('jenis', 'polda')->get(['id', 'kode', 'path'])->keyBy('kode');
        $mabes = Satuan::query()->where('jenis', 'mabes')->first(['id']);
        $peta = []; // kode Polda => [nama huruf kecil => id satuan]
        $isi = [];

        foreach ((array) config('akun_resmi.satuan', []) as $baris) {
            $polda = $poldaSatuan[$baris['polda'] ?? ''] ?? null;
            $nama = mb_strtolower((string) ($baris['nama'] ?? ''));
            $id = null;
            if ($polda !== null) {
                $peta[$polda->kode] ??= Satuan::query()->denganTurunan($polda)->get(['id', 'nama', 'jenis'])
                    ->mapWithKeys(fn ($s) => [mb_strtolower($s->nama) => $s->id])->all();
                $id = str_starts_with($nama, 'polda ') ? $polda->id : ($peta[$polda->kode][$nama] ?? null);
            }
            if ($id === null) {
                $this->tidakCocok++;

                continue;
            }
            foreach ((array) $baris['akun'] as $platform => $handle) {
                $isi[] = ['satuan_id' => $id, 'platform' => $platform, 'handle' => mb_strtolower((string) $handle)];
            }
        }

        if ($mabes !== null) {
            foreach ((array) config('akun_resmi.pusat.instagram', []) as $handle) {
                $isi[] = ['satuan_id' => $mabes->id, 'platform' => 'instagram', 'handle' => $handle];
            }
        }

        foreach (array_chunk($isi, 200) as $bagian) {
            AkunMedsosSatuan::query()->insertOrIgnore(array_map(fn ($b) => $b + ['created_at' => now(), 'updated_at' => now()], $bagian));
        }
        AkunResmi::lupakan();

        $this->command?->info('AkunMedsosSatuanSeeder: '.AkunMedsosSatuan::query()->count()." akun, {$this->tidakCocok} baris config tidak cocok dengan satuan.");
    }
}
