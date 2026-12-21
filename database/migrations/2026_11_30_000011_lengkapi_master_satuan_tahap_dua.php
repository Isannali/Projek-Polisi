<?php

use Database\Seeders\MasterSatuanSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Tahap dua: 10 alamat Polres Jatim yang sebelumnya perlu_cek kini terverifikasi dua sumber.
        // Seeder hanya mengisi kolom kosong, jadi aman dijalankan ulang di basis data yang sudah memakai tahap satu.
        (new MasterSatuanSeeder)->run();
    }

    public function down(): void
    {
        // Pengisian data, bukan skema: tidak ada yang dibatalkan.
    }
};
