<?php

use Database\Seeders\MasterSatuanSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Isi alamat/koordinat satuan yang sudah ada; pada database baru tidak ada baris sehingga tidak berbuat apa-apa.
        (new MasterSatuanSeeder)->run();
    }

    public function down(): void
    {
        // Pengisian data, bukan skema: tidak ada yang dibatalkan.
    }
};
