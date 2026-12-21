<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satu baris per izin run pengambilan data (dan per biaya autonomus saat Ambil data sekarang). Semua proses membaca tabel ini,
     * jadi run yang sedang berjalan di proses lain ikut mengurangi sisa jatah.
     */
    public function up(): void
    {
        Schema::create('buku_kredit', function (Blueprint $table) {
            $table->id();
            $table->string('pos', 12); // konten | pantau | komentar | manual
            $table->string('platform', 20);
            $table->string('proses', 8); // proses PHP yang meminta izin: membedakan run sendiri dari run proses lain
            $table->decimal('cadangan_usd', 12, 6);
            $table->decimal('riil_usd', 12, 6)->nullable(); // null = run belum selesai
            $table->timestamp('dibuat_pada')->index();
        });

        // Tiap bacaan angka kumulatif akun pengambilan data. Titik awal jam dan hari dihitung dari sini, bukan dari cache.
        Schema::create('bacaan_akun', function (Blueprint $table) {
            $table->id();
            $table->decimal('terpakai_usd', 12, 6);
            $table->timestamp('dibaca_pada')->index();
        });

        // Titik awal hari dan jam ini yang masih di cache dibawa serta, supaya pemakaian hari deploy tidak terlupa.
        $kini = now('Asia/Jakarta');
        $cache = Cache::store('database');
        foreach ([[$cache->get('apify:awal-hari:'.$kini->toDateString()), $kini->copy()->startOfDay()],
            [$cache->get('apify:awal-jam:'.$kini->format('Y-m-d-H')), $kini->copy()->startOfHour()]] as [$usd, $pada]) {
            if (is_numeric($usd)) {
                DB::table('bacaan_akun')->insert(['terpakai_usd' => $usd, 'dibaca_pada' => $pada->utc()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bacaan_akun');
        Schema::dropIfExists('buku_kredit');
    }
};
