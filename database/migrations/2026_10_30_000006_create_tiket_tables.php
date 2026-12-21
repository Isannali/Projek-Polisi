<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tiket dan catatannya (A5 bagian 6). Tabel log, komentar, bukti, dan hasil cek
     * bersifat append-only: dijaga di model, tidak ada endpoint ubah atau hapus.
     */
    public function up(): void
    {
        Schema::create('tiket', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 40)->unique();
            $table->foreignId('isu_id')->nullable()->constrained('isu')->nullOnDelete();
            $table->foreignId('satuan_tujuan_id')->constrained('satuan')->restrictOnDelete();
            $table->string('status', 30)->default('baru');
            $table->string('tingkat_urgensi', 10);
            $table->string('ringkasan', 255);
            $table->string('wilayah_teks', 255)->nullable();
            $table->text('rekomendasi_awal')->nullable();
            $table->foreignId('pic_pengguna_id')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamp('sla_batas_at')->nullable();
            $table->foreignId('dibuat_oleh')->constrained('pengguna')->restrictOnDelete();
            $table->timestamp('ditutup_pada')->nullable();
            $table->foreignId('ditutup_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->unsignedSmallInteger('poin_respons')->nullable();
            $table->timestamps();
            $table->index(['satuan_tujuan_id', 'status']);
        });

        Schema::create('tiket_status_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tiket_id')->constrained('tiket')->restrictOnDelete();
            $table->string('dari', 30)->nullable();
            $table->string('ke', 30);
            $table->foreignId('oleh_pengguna_id')->constrained('pengguna')->restrictOnDelete();
            $table->text('catatan')->nullable();
            $table->timestamp('waktu');
            $table->index(['tiket_id', 'waktu']);
        });

        Schema::create('tiket_komentar', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tiket_id')->constrained('tiket')->restrictOnDelete();
            $table->foreignId('pengguna_id')->constrained('pengguna')->restrictOnDelete();
            $table->text('isi');
            $table->timestamp('waktu');
            $table->index(['tiket_id', 'waktu']);
        });

        Schema::create('tiket_bukti', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tiket_id')->constrained('tiket')->restrictOnDelete();
            $table->string('jenis', 20);
            $table->string('berkas_path', 255)->nullable();
            $table->string('tautan', 2048)->nullable();
            $table->string('sha256', 64)->nullable();
            $table->foreignId('diunggah_oleh')->constrained('pengguna')->restrictOnDelete();
            $table->timestamp('waktu');
        });

        Schema::create('hasil_cek', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tiket_id')->constrained('tiket')->restrictOnDelete();
            $table->string('hasil', 10);
            $table->foreignId('dicatat_oleh')->constrained('pengguna')->restrictOnDelete();
            $table->timestamp('waktu');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hasil_cek');
        Schema::dropIfExists('tiket_bukti');
        Schema::dropIfExists('tiket_komentar');
        Schema::dropIfExists('tiket_status_log');
        Schema::dropIfExists('tiket');
    }
};
