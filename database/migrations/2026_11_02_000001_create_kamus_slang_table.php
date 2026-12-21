<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahan kamus slang dan plesetan dari Super Admin. Dibaca bersama daftar bawaan di
     * NormalisasiSlang; entri di sini menimpa bawaan bila bentuknya sama.
     */
    public function up(): void
    {
        Schema::create('kamus_slang', function (Blueprint $table) {
            $table->id();
            $table->string('bentuk', 80)->unique();
            $table->string('baku', 120);
            $table->boolean('aktif')->default(true);
            $table->foreignId('diubah_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kamus_slang');
    }
};
