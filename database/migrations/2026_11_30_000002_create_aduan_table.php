<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aduan', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 24)->unique();
            $table->string('kanal', 20)->default('web');
            $table->string('nama_pelapor', 120)->nullable();
            // Kontak pelapor disimpan terenkripsi (cast "encrypted"), jadi kolomnya teks panjang.
            $table->text('kontak')->nullable();
            $table->text('isi');
            $table->string('lokasi_teks', 255)->nullable();
            $table->foreignId('satuan_wilayah_id')->nullable()->constrained('satuan')->nullOnDelete();
            // belum_lengkap, lengkap, menjadi_tiket, ditolak.
            $table->string('status', 20)->default('belum_lengkap')->index();
            $table->text('alasan_tolak')->nullable();
            $table->foreignId('tiket_id')->nullable()->constrained('tiket')->nullOnDelete();
            $table->string('kunci_idempotensi', 100)->nullable()->unique();
            $table->foreignId('diproses_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aduan');
    }
};
