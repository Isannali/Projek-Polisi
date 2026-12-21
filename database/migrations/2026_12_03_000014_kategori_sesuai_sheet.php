<?php

use Database\Seeders\KataKunciSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Topik kata kunci utama dikembalikan sesuai daftar "Kategori Kata Kunci" (spreadsheet). Kata yang sudah dipindah
 * admin di Master Data ikut dikembalikan; kata yang tidak ada di daftar tidak disentuh. Basis data kosong dilewati:
 * seeder yang mengisinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('kata_kunci')->where('kelompok', 'utama')->exists()) {
            (new KataKunciSeeder)->terapkanUtama();
        }
    }

    public function down(): void
    {
        // Topik hasil admin tidak dipulihkan, sama seperti migrasi kategori_dua_belas.
    }
};
