<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Peran R1–R10 (A5 bagian 3) dan akun pengguna. Cakupan satuan tiap peran ada di
     * `pengguna_peran.cakupan_satuan_id`.
     */
    public function up(): void
    {
        Schema::create('peran', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 4)->unique();
            $table->string('nama', 60);
        });

        Schema::create('pengguna', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 120);
            $table->string('nrp', 30)->nullable()->unique();
            $table->string('email')->unique();
            $table->foreignId('satuan_id')->constrained('satuan')->restrictOnDelete();
            $table->string('password');
            $table->boolean('aktif')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('pengguna_peran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengguna_id')->constrained('pengguna')->cascadeOnDelete();
            $table->foreignId('peran_id')->constrained('peran')->restrictOnDelete();
            $table->foreignId('cakupan_satuan_id')->constrained('satuan')->restrictOnDelete();
            $table->timestamp('berlaku_sampai')->nullable();
            $table->unique(['pengguna_id', 'peran_id', 'cakupan_satuan_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengguna_peran');
        Schema::dropIfExists('pengguna');
        Schema::dropIfExists('peran');
    }
};
