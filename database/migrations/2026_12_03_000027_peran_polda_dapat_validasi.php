<?php

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Models\Peran;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Peran tambahan "Polda" disalin dari Supervisor saat validasi masih hanya di Mabes, jadi daftar haknya tidak
     * memuat Validasi dan Buka kembali. Validasi kini di Mabes dan Polda (3 Desember 2026). Bisa diubah lagi dari
     * matriks Hak akses.
     */
    public function up(): void
    {
        $this->ubah(fn (array $hak) => array_values(array_unique([...$hak, Hak::TiketValidasi->value, Hak::TiketBuka->value])));
    }

    public function down(): void
    {
        $this->ubah(fn (array $hak) => array_values(array_diff($hak, [Hak::TiketValidasi->value, Hak::TiketBuka->value])));
    }

    private function ubah(callable $olah): void
    {
        Peran::where('nama', 'Polda')->get()
            ->filter(fn (Peran $peran) => ! $peran->bawaan() && $peran->dasar === PeranKode::Supervisor)
            ->each(fn (Peran $peran) => $peran->update(['hak' => $olah($peran->daftarHak())]));
    }
};
