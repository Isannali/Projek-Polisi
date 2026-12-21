<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Asal data: kosong untuk pengambilan biasa, 'cepat' untuk yang dibuat ambil cepat (tanpa notifikasi). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sumber_konten', fn (Blueprint $table) => $table->string('asal', 12)->nullable()->index());
        Schema::table('isu', fn (Blueprint $table) => $table->string('asal', 12)->nullable());
    }

    public function down(): void
    {
        Schema::table('sumber_konten', function (Blueprint $table) {
            $table->dropIndex(['asal']);
            $table->dropColumn('asal');
        });
        Schema::table('isu', fn (Blueprint $table) => $table->dropColumn('asal'));
    }
};
