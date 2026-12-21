<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sumber konten, isu, dan mention (A5 bagian 4–5).
     */
    public function up(): void
    {
        Schema::create('sumber_konten', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->string('tautan', 2048);
            $table->string('akun', 120)->nullable();
            $table->string('hash_konten', 64)->unique();
            $table->text('teks');
            $table->unsignedBigInteger('impresi')->default(0);
            $table->unsignedBigInteger('engagement')->default(0);
            $table->timestamp('diambil_pada');
            $table->timestamps();
            $table->index(['platform', 'diambil_pada']);
        });

        Schema::create('isu', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kata_kunci_id')->constrained('kata_kunci')->restrictOnDelete();
            $table->foreignId('satuan_wilayah_id')->nullable()->constrained('satuan')->nullOnDelete();
            $table->string('ringkasan', 255);
            $table->decimal('skor', 6, 2)->default(0);
            $table->string('level', 10)->default('rendah');
            $table->json('faktor');
            $table->unsignedInteger('versi_bobot')->default(1);
            $table->timestamp('dihitung_pada')->nullable();
            $table->timestamps();
            $table->index(['satuan_wilayah_id', 'created_at']);
        });

        Schema::create('mention', function (Blueprint $table) {
            $table->id();
            $table->foreignId('isu_id')->constrained('isu')->restrictOnDelete();
            $table->foreignId('sumber_konten_id')->constrained('sumber_konten')->restrictOnDelete();
            $table->string('jenis', 20);
            $table->foreignId('akun_resmi_satuan_id')->nullable()->constrained('satuan')->nullOnDelete();
            $table->timestamps();
            $table->unique(['isu_id', 'sumber_konten_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mention');
        Schema::dropIfExists('isu');
        Schema::dropIfExists('sumber_konten');
    }
};
