<?php

use Database\Seeders\SatuanJajaranSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Polres di luar Jatim. Pada database baru belum ada Mabes sehingga tidak berbuat apa-apa.
        (new SatuanJajaranSeeder)->run();
    }

    public function down(): void
    {
        // Data, bukan skema: satuan bisa sudah dipakai tiket atau akun, jadi tidak dihapus.
    }
};
