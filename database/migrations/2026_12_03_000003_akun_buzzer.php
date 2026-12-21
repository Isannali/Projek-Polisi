<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Akun yang ditandai petugas sebagai buzzer: komentarnya tidak dihitung sebagai opini publik.
        Schema::create('akun_buzzer', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 30);
            $table->string('akun', 150);             // huruf kecil tanpa @
            $table->string('alasan', 300)->nullable();
            $table->foreignId('ditandai_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamps();
            $table->unique(['platform', 'akun']);
        });

        Schema::table('komentar_postingan', function (Blueprint $table) {
            $table->string('sentimen_oleh', 12)->nullable();   // autonomus | kamus
        });
    }

    public function down(): void
    {
        Schema::table('komentar_postingan', fn (Blueprint $table) => $table->dropColumn('sentimen_oleh'));
        Schema::dropIfExists('akun_buzzer');
    }
};
