<?php

use Database\Seeders\KataKunciSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Produksi hanya menjalankan seeder saat bootstrap pertama, jadi dua belas kategori diterapkan di sini.
 * Basis data kosong dilewati: seeder yang mengisinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('kata_kunci')->where('kelompok', 'utama')->exists()) {
            // Batas 12 kata aktif di model lahir setelah migrasi ini; migrasi 000019 yang memangkasnya.
            $maks = config('ews.kata_kunci_maks_aktif');
            config(['ews.kata_kunci_maks_aktif' => PHP_INT_MAX]);
            try {
                (new KataKunciSeeder)->terapkanUtama();
            } finally {
                config(['ews.kata_kunci_maks_aktif' => $maks]);
            }
        }
    }

    public function down(): void
    {
        // Topik lama tidak dipulihkan: kata yang dipindah atau ditambah dibiarkan.
    }
};
