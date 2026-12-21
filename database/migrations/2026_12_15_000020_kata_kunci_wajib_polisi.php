<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kata umum (anak, sekolah, korban, ...) hanya dicari dan dipetakan bila bersama istilah polisi (rancangan jadwal rolling, AND). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kata_kunci', function (Blueprint $table) {
            $table->boolean('wajib_polisi')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('kata_kunci', function (Blueprint $table) {
            $table->dropColumn('wajib_polisi');
        });
    }
};
