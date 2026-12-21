<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Koreksi manual sentimen ke negatif (18 Des 2026). Hasil asli Autonomus tetap di sumber_konten.penilaian_ai;
 * tabel ini menyimpan siapa, kapan, mengapa, dan nilai sebelumnya, sekaligus contoh salah nilai untuk perbaikan aturan Autonomus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('koreksi_sentimen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sumber_konten_id')->constrained('sumber_konten')->cascadeOnDelete();
            $table->foreignId('isu_id')->nullable()->constrained('isu')->nullOnDelete();
            $table->string('dari_sentimen', 20)->nullable();
            $table->decimal('dari_skor', 6, 2)->nullable();
            $table->decimal('ke_skor', 6, 2);
            $table->text('alasan');
            $table->foreignId('oleh_id')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamps();
            $table->index('sumber_konten_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('koreksi_sentimen');
    }
};
