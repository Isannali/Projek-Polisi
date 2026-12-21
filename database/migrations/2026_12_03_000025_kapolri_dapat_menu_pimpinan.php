<?php

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Models\Peran;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Peran Kapolri (peran tambahan berdasar Mabes) membuka menu Pimpinan: Prioritas pimpinan dan Ringkasan nasional
     * (2 Desember 2026). Mabes dan Polda tetap tanpa menu itu. Bisa diubah lagi dari matriks Hak akses.
     */
    public function up(): void
    {
        $this->ubah(fn (array $hak) => array_values(array_unique([...$hak, Hak::MenuPimpinan->value, Hak::MenuKapolri->value])));
    }

    public function down(): void
    {
        $this->ubah(fn (array $hak) => array_values(array_diff($hak, [Hak::MenuPimpinan->value, Hak::MenuKapolri->value])));
    }

    private function ubah(callable $olah): void
    {
        Peran::where('nama', 'Kapolri')->get()
            ->filter(fn (Peran $peran) => ! $peran->bawaan() && $peran->dasar === PeranKode::CommandCenter)
            ->each(fn (Peran $peran) => $peran->update(['hak' => $olah($peran->daftarHak())]));
    }
};
