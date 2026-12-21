<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Konfigurasi skor dan ambang yang bisa diubah tanpa mengubah kode (A4).
     * Setiap baris bersifat versi: skor lama tetap merujuk versi bobot yang dipakai saat dihitung.
     */
    public function up(): void
    {
        Schema::create('bobot_ews', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('versi');
            $table->string('faktor', 40);
            $table->decimal('bobot', 5, 4);
            $table->decimal('batas', 12, 2);
            $table->timestamp('berlaku_dari');
            $table->timestamps();
            $table->unique(['versi', 'faktor']);
        });

        Schema::create('ambang_level', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('versi');
            $table->string('level', 10);
            $table->unsignedBigInteger('batas_bawah');
            $table->timestamp('berlaku_dari');
            $table->timestamps();
            $table->unique(['versi', 'level']);
        });

        Schema::create('pengaturan', function (Blueprint $table) {
            $table->string('kunci', 80)->primary();
            $table->json('nilai');
            $table->foreignId('diubah_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaturan');
        Schema::dropIfExists('ambang_level');
        Schema::dropIfExists('bobot_ews');
    }
};
