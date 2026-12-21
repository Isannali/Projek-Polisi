<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Teks e-flyer yang bisa diubah Humas (klaim, ajakan) dan pilihan menampilkan gambar postingan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('klarifikasi_hoaks', function (Blueprint $table) {
            $table->text('klaim')->nullable();
            $table->string('ajakan', 120)->nullable();
            $table->boolean('tampil_gambar')->default(true);
            $table->json('teks_flyer')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('klarifikasi_hoaks', fn (Blueprint $table) => $table->dropColumn(['klaim', 'ajakan', 'tampil_gambar', 'teks_flyer']));
    }
};
