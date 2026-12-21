<?php

namespace Database\Seeders;

use App\Enums\PeranKode;
use App\Models\Pengguna;
use App\Models\PenugasanPeran;
use App\Models\Peran;
use App\Models\Satuan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Akun contoh UNTUK PENGEMBANGAN LOKAL saja (satu akun per peran R1–R10).
 * Jangan dijalankan di produksi. Jalankan: php artisan db:seed --class=AkunLokalSeeder
 */
class AkunLokalSeeder extends Seeder
{
    public const SANDI = 'senlert-lokal-123';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('AkunLokalSeeder tidak boleh dijalankan di produksi.');
        }

        // email => [peran, kode satuan cakupan]
        $akun = [
            'r1@senlert.test' => [PeranKode::SuperAdmin, 'MABES'],
            'r2@senlert.test' => [PeranKode::Operator, 'MABES'],
            'r3@senlert.test' => [PeranKode::CommandCenter, 'MABES'],
            'r4@senlert.test' => [PeranKode::Supervisor, 'JATIM'],
            'r5@senlert.test' => [PeranKode::PiketSpkt, 'SURABAYA'],
            'r9@senlert.test' => [PeranKode::Validator, 'MABES'],
            'r10@senlert.test' => [PeranKode::Pimpinan, 'MABES'],
        ];

        // Satu Supervisor per Polda supaya alur lokal dan e2e bisa dijalankan di Polda mana pun, bukan hanya Jatim.
        foreach (Satuan::where('jenis', 'polda')->pluck('kode') as $kodePolda) {
            $akun['supervisor.'.strtolower($kodePolda).'@senlert.test'] = [PeranKode::Supervisor, $kodePolda];
        }

        foreach ($akun as $email => [$kode, $kodeSatuan]) {
            $satuan = Satuan::where('kode', $kodeSatuan)->firstOrFail();

            $pengguna = Pengguna::updateOrCreate(['email' => $email], [
                'nama' => $kode->label().' (lokal)',
                'satuan_id' => $satuan->id,
                'password' => Hash::make(self::SANDI),
                'aktif' => true,
                'harus_ganti_sandi' => false,
            ]);

            PenugasanPeran::updateOrCreate([
                'pengguna_id' => $pengguna->id,
                'peran_id' => Peran::where('kode', $kode->value)->firstOrFail()->id,
                'cakupan_satuan_id' => $satuan->id,
            ]);
        }

        // Satu akun dengan banyak peran, untuk menguji pemilih peran sesi.
        $multi = Pengguna::updateOrCreate(['email' => 'multi@senlert.test'], [
            'nama' => 'Multi Peran (lokal)',
            'satuan_id' => Satuan::where('kode', 'SURABAYA')->firstOrFail()->id,
            'password' => Hash::make(self::SANDI),
            'aktif' => true,
            'harus_ganti_sandi' => false,
        ]);
        foreach ([[PeranKode::PiketSpkt, 'SURABAYA'], [PeranKode::Supervisor, 'JATIM'], [PeranKode::CommandCenter, 'MABES']] as [$kode, $kodeSatuan]) {
            PenugasanPeran::updateOrCreate([
                'pengguna_id' => $multi->id,
                'peran_id' => Peran::where('kode', $kode->value)->firstOrFail()->id,
                'cakupan_satuan_id' => Satuan::where('kode', $kodeSatuan)->firstOrFail()->id,
            ]);
        }
    }
}
