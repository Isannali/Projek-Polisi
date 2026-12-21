<?php

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Models\Peran;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Polda boleh membuat tiket (3 Desember 2026). Peran Polda di produksi menyimpan daftar hak sendiri (salinan Supervisor),
     * jadi hak bawaan baru di kode tidak sampai ke sana. Peran berdasar Supervisor dengan hak null ikut hak bawaan.
     */
    public function up(): void
    {
        $this->ubah(fn (array $hak) => array_values(array_unique([...$hak, Hak::TiketBuat->value])));
    }

    public function down(): void
    {
        $this->ubah(fn (array $hak) => array_values(array_diff($hak, [Hak::TiketBuat->value])));
    }

    private function ubah(callable $olah): void
    {
        Peran::whereNotNull('hak')->get()
            ->filter(fn (Peran $peran) => $peran->dasar === PeranKode::Supervisor)
            ->each(fn (Peran $peran) => $peran->update(['hak' => $olah($peran->hak)]));
    }
};
