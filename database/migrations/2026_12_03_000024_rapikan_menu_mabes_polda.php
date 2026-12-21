<?php

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Models\Peran;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Menu pengaturan hanya untuk Super Admin (2 Desember 2026). Mabes tanpa Pimpinan dan menu administrasi;
     * Polda (semua peran berdasar Supervisor, di Polda mana pun) juga tanpa Evaluasi. Hak bawaan sudah diubah di kode;
     * migrasi ini untuk peran yang menyimpan daftar hak sendiri. Hak tetap bisa dibuka lagi dari matriks Hak akses.
     */
    public function up(): void
    {
        $atur = [Hak::MenuPimpinan, Hak::AdminSatuan, Hak::AdminBerita, Hak::AdminKonfigurasi, Hak::AdminParameter];
        $cabut = [
            PeranKode::CommandCenter->value => array_column($atur, 'value'),
            PeranKode::Supervisor->value => array_column([...$atur, Hak::MenuKpi, Hak::MenuLaporan], 'value'),
        ];

        Peran::whereNotNull('hak')->get()
            ->filter(fn (Peran $peran) => isset($cabut[$peran->dasar->value]))
            ->each(fn (Peran $peran) => $peran->update(['hak' => array_values(array_diff($peran->hak, $cabut[$peran->dasar->value]))]));
    }

    public function down(): void {}
};
