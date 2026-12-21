<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal kata kunci bergilir (15 Des 2026): tiap kata bisa masuk lapis inti (dicari tiap jam) atau satu tema yang
 * mengikuti jadwal jam, dan punya varian istilah untuk pencarian berita dan pemetaan. Jadwal sendiri ada di
 * tabel pengaturan (kunci jadwal_tema); selama kosong, putaran rutin tetap memakai kata kunci aktif seperti sebelumnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kata_kunci', function (Blueprint $table) {
            $table->string('tema', 80)->nullable();
            $table->boolean('inti')->default(false);
            $table->json('varian')->nullable();
        });

        // Permintaan Mas Bram: cari juga oknum polisi nakal. Istilah ini yang dipakai warga di data 1–15 Des 2026.
        DB::table('kata_kunci')->where('kata', 'oknum polisi')->whereNotIn('kelompok', ['Sistem', 'khusus'])
            ->update(['varian' => json_encode(['polisi nakal', 'oknum polri', 'oknum anggota', 'propam', 'no viral no justice'])]);
    }

    public function down(): void
    {
        Schema::table('kata_kunci', function (Blueprint $table) {
            $table->dropColumn(['tema', 'inti', 'varian']);
        });
    }
};
