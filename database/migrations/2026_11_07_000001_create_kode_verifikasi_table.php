<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tantangan OTP setelah kata sandi benar. Kode itu sendiri tidak pernah disimpan; yang tersimpan hanya hash-nya.
     */
    public function up(): void
    {
        Schema::create('kode_verifikasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengguna_id')->constrained('pengguna')->cascadeOnDelete();
            $table->string('tantangan', 40)->unique();
            $table->string('kode_hash');
            $table->timestamp('kadaluarsa_pada');
            $table->unsignedTinyInteger('percobaan')->default(0);
            $table->timestamp('dipakai_pada')->nullable();
            $table->timestamps();

            $table->index(['pengguna_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kode_verifikasi');
    }
};
