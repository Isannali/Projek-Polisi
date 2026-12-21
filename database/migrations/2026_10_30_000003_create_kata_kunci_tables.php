<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kata kunci (A5 bagian 4). Setiap perubahan disalin ke `kata_kunci_riwayat` (append-only).
     */
    public function up(): void
    {
        Schema::create('kata_kunci', function (Blueprint $table) {
            $table->id();
            $table->string('kelompok', 20);
            $table->string('kata', 120);
            $table->boolean('aktif')->default(true);
            $table->unsignedInteger('versi')->default(1);
            $table->foreignId('diubah_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamp('diubah_pada')->nullable();
            $table->timestamps();
            $table->unique(['kelompok', 'kata']);
        });

        Schema::create('kata_kunci_riwayat', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kata_kunci_id')->constrained('kata_kunci')->restrictOnDelete();
            $table->string('kelompok', 20);
            $table->string('kata', 120);
            $table->boolean('aktif');
            $table->unsignedInteger('versi');
            $table->foreignId('diubah_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamp('dicatat_pada');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kata_kunci_riwayat');
        Schema::dropIfExists('kata_kunci');
    }
};
