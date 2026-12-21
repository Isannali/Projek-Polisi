<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Kata kunci sistem untuk pencarian Kapolri tiap siklus. Tidak aktif: tidak ikut rotasi dan tidak tampil di halaman Kata kunci. */
    public function up(): void
    {
        $kata = (string) config('ews.mention.kapolri_kata');
        if (! DB::table('kata_kunci')->where('kelompok', 'Sistem')->where('kata', $kata)->exists()) {
            DB::table('kata_kunci')->insert(['kelompok' => 'Sistem', 'kata' => $kata, 'aktif' => false, 'versi' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('kata_kunci')->where('kelompok', 'Sistem')->where('kata', (string) config('ews.mention.kapolri_kata'))->delete();
    }
};
