<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Siaran live dari akun yang dipantau. Komentar disimpan sebagai hitungan dan contoh tanpa nama penulis. */
    public function up(): void
    {
        Schema::create('siaran_live', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->string('akun', 100);
            $table->string('id_siaran', 64);
            $table->string('judul', 300)->nullable();
            $table->string('tautan', 500);
            $table->unsignedBigInteger('penonton')->nullable();
            $table->unsignedInteger('komentar_dicek')->default(0);
            $table->unsignedInteger('komentar_negatif')->default(0);
            $table->json('contoh_negatif')->nullable();
            $table->timestamp('mulai_pada')->nullable();
            $table->timestamp('terakhir_pada');
            $table->timestamp('selesai_pada')->nullable();
            $table->timestamp('diperingatkan_pada')->nullable();
            $table->timestamps();
            $table->unique(['platform', 'id_siaran']);
            $table->index(['platform', 'akun', 'selesai_pada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('siaran_live');
    }
};
