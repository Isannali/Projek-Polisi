<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kapan penilaian ulang terakhir gagal untuk postingan yang menunggu: yang gagal pindah ke belakang antrean. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sumber_konten', fn (Blueprint $table) => $table->timestamp('penilaian_dicoba_pada')->nullable());
    }

    public function down(): void
    {
        Schema::table('sumber_konten', fn (Blueprint $table) => $table->dropColumn('penilaian_dicoba_pada'));
    }
};
