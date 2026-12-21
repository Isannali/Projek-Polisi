<?php

use App\Enums\Hak;
use App\Models\Peran;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Peran Polda tidak lagi membuka Antrean alert (2 Desember 2026): Mabes memilah alert dan mengirim tiket, Polda bekerja
     * dari tiket. Karena notifikasi naik level hanya dikirim ke pemegang hak Antrean, notifikasi itu ikut berhenti.
     * Hak tetap bisa dikembalikan dari matriks Hak akses.
     */
    public function up(): void
    {
        Peran::where('nama', 'Polda')->get()->reject(fn (Peran $p) => $p->bawaan())->each(function (Peran $p) {
            $p->update(['hak' => array_values(array_diff($p->daftarHak(), [Hak::MenuAlarm->value]))]);
        });
    }

    public function down(): void
    {
        Peran::where('nama', 'Polda')->get()->reject(fn (Peran $p) => $p->bawaan())->each(function (Peran $p) {
            $p->update(['hak' => array_values(array_unique([...$p->daftarHak(), Hak::MenuAlarm->value]))]);
        });
    }
};
