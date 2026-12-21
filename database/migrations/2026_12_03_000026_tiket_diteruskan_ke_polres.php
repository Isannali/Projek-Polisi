<?php

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Models\Peran;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Polda meneruskan tiket ke Polres, dan Polres boleh menolak tiket yang bukan wilayahnya (3 Desember 2026).
     * `teruskan_dari_satuan_id` = Polda pengirim, tempat tiket kembali bila Polres menolak.
     * Peran di produksi menyimpan daftar hak sendiri, jadi hak baru ditambahkan ke daftar itu; peran dengan hak null ikut bawaan.
     */
    public function up(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            $table->foreignId('teruskan_dari_satuan_id')->nullable()->constrained('satuan')->nullOnDelete();
        });

        $this->ubah(fn (array $hak, array $tambah) => array_values(array_unique([...$hak, ...$tambah])));
    }

    public function down(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            $table->dropConstrainedForeignId('teruskan_dari_satuan_id');
        });

        $this->ubah(fn (array $hak, array $tambah) => array_values(array_diff($hak, $tambah)));
    }

    private function ubah(callable $olah): void
    {
        Peran::whereNotNull('hak')->get()->each(function (Peran $peran) use ($olah) {
            // Nilai literal: enum PeranKode tidak lagi memuat R6 (peran Polres dihapus 7 Des 2026).
            $tambah = match ($peran->getRawOriginal('dasar')) {
                'R4' => [Hak::TiketTeruskanPolres->value, Hak::TiketKembalikan->value],
                'R5', 'R6' => [Hak::TiketKembalikan->value],
                default => [],
            };

            if ($tambah) {
                $peran->update(['hak' => $olah($peran->hak, $tambah)]);
            }
        });
    }
};
