<?php

namespace Database\Seeders;

use App\Enums\PeranKode;
use App\Models\Peran;
use App\Models\Satuan;
use Illuminate\Database\Seeder;

/**
 * Data awal: peran R1–R10 dan hierarki satuan contoh. Akun pengguna tidak di-seed
 * (kata sandi tidak disimpan di repo).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PeranKode::cases() as $kode) {
            Peran::updateOrCreate(['kode' => $kode->value], ['nama' => $kode->label()]);
        }
        Peran::firstOrCreate(['kode' => Peran::KODE_OWNER], ['nama' => 'Owner', 'dasar' => PeranKode::SuperAdmin]);

        $mabes = $this->satuan(null, 'mabes', 'Mabes Polri', 'MABES');
        $polda = $this->satuan($mabes, 'polda', 'Polda Jawa Timur', 'JATIM');
        $polrestabes = $this->satuan($polda, 'polrestabes', 'Polrestabes Surabaya', 'SURABAYA');
        $this->satuan($polrestabes, 'polsek', 'Polsek Tegalsari', 'SURABAYA-TEGALSARI');

        // Jajaran semua Polda ikut di-seed supaya DB baru (lokal, e2e, CI) nasional, bukan hanya Jawa Timur.
        // PHPUnit dikecualikan: 512 satuan per uji menambah waktu suite 44%; uji yang perlu jajaran memanggil seeder-nya sendiri.
        $jajaran = app()->runningUnitTests() ? [] : [SatuanJatimSeeder::class, SatuanJajaranSeeder::class];
        $this->call([SatuanPoldaSeeder::class, ...$jajaran, MasterSatuanSeeder::class, KataKunciSeeder::class, AkunMedsosSatuanSeeder::class]);
    }

    private function satuan(?Satuan $induk, string $jenis, string $nama, string $kode): Satuan
    {
        $satuan = Satuan::updateOrCreate(
            ['kode' => $kode],
            ['jenis' => $jenis, 'nama' => $nama, 'parent_id' => $induk?->id, 'path' => '', 'aktif' => true, 'lintang' => Satuan::KOORDINAT[$kode][0] ?? null, 'bujur' => Satuan::KOORDINAT[$kode][1] ?? null],
        );

        $satuan->update(['path' => Satuan::pathUntuk($induk, $satuan->id)]);

        return $satuan;
    }
}
