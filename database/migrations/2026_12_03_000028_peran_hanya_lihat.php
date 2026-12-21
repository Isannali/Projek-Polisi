<?php

use App\Enums\PeranKode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Peran hanya-lihat: membuka menu yang dicentang di matriks, tanpa aksi apa pun (buat, ubah, hapus).
     * Kapolri (peran tambahan berdasar Mabes) hanya memantau (3 Desember 2026).
     */
    public function up(): void
    {
        Schema::table('peran', fn (Blueprint $table) => $table->boolean('hanya_lihat')->default(false));

        DB::table('peran')->where('nama', 'Kapolri')->where('kode', 'like', 'C%')
            ->where('dasar', PeranKode::CommandCenter->value)->update(['hanya_lihat' => true]);
    }

    public function down(): void
    {
        Schema::table('peran', fn (Blueprint $table) => $table->dropColumn('hanya_lihat'));
    }
};
