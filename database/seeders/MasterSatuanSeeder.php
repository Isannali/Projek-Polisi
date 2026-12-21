<?php

namespace Database\Seeders;

use App\Models\Satuan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mengisi alamat dan koordinat satuan dari database/data/master_satuan.php.
 * Idempoten: hanya kolom yang masih kosong yang diisi; isian admin tidak ditimpa.
 * Kolom telepon (nomor WhatsApp piket) sengaja tidak disentuh.
 */
class MasterSatuanSeeder extends Seeder
{
    public function run(): void
    {
        $data = require database_path('data/master_satuan.php');
        $terisi = 0;

        DB::transaction(function () use ($data, &$terisi) {
            // Koordinat bawaan (Polda, Mabes, Surabaya) dari Satuan::KOORDINAT.
            foreach (Satuan::whereIn('jenis', ['mabes', 'polda'])->orWhere('kode', 'SURABAYA')->get() as $satuan) {
                $baris = ['alamat' => $data['polda'][$satuan->kode]['alamat'] ?? null];
                [$baris['lintang'], $baris['bujur']] = Satuan::KOORDINAT[$satuan->kode] ?? [null, null];
                $terisi += $this->isi($satuan, $baris);
            }

            $jatim = Satuan::where('kode', 'JATIM')->first();
            foreach ($jatim ? $data['polres_jatim'] : [] as $nama => $baris) {
                $satuan = Satuan::where('parent_id', $jatim->id)->where('nama', $nama)->first();
                $terisi += $satuan ? $this->isi($satuan, $baris) : 0;
            }

            // Sesudah data kantor di atas: titik perkiraan (pusat kabupaten/kota, bukan letak kantor) untuk Polres semua Polda.
            foreach (require database_path('data/koordinat_satuan.php') as $kodePolda => $daftar) {
                $polda = Satuan::where('jenis', 'polda')->where('kode', $kodePolda)->first();
                foreach ($polda ? Satuan::denganTurunan($polda)->whereNull('lintang')->whereIn('nama', array_keys($daftar))->get() : [] as $satuan) {
                    $terisi += $this->isi($satuan, ['lintang' => $daftar[$satuan->nama][0], 'bujur' => $daftar[$satuan->nama][1]]);
                }
            }
        });

        $this->command?->info("MasterSatuanSeeder: {$terisi} kolom satuan diisi.");
    }

    /** @param array<string, mixed> $baris */
    private function isi(Satuan $satuan, array $baris): int
    {
        $baru = [];
        foreach (['alamat', 'lintang', 'bujur'] as $kolom) {
            $nilai = $baris[$kolom] ?? null;
            if (($satuan->{$kolom} === null || $satuan->{$kolom} === '') && $nilai !== null && $nilai !== '') {
                $baru[$kolom] = $kolom === 'alamat' ? Str::limit((string) $nilai, 255, '') : $nilai;
            }
        }

        if ($baru !== []) {
            $satuan->update($baru);
        }

        return count($baru);
    }
}
