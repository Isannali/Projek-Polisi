<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Waktu bukti diubah pengunggah, dan waktu penerima link mengirim ulang ke validator setelah tiket dikembalikan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tiket_bukti', fn (Blueprint $t) => $t->timestamp('diubah_pada')->nullable());
        Schema::table('tiket_disposisi', fn (Blueprint $t) => $t->timestamp('dikirim_ulang_pada')->nullable());
    }

    public function down(): void
    {
        Schema::table('tiket_bukti', fn (Blueprint $t) => $t->dropColumn('diubah_pada'));
        Schema::table('tiket_disposisi', fn (Blueprint $t) => $t->dropColumn('dikirim_ulang_pada'));
    }
};
