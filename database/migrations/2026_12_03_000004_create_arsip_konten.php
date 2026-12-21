<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Catatan arsip bulanan konten media sosial: diunduh dulu, baru boleh dihapus dari SAS. */
    public function up(): void
    {
        Schema::create('arsip_konten', function (Blueprint $table) {
            $table->id();
            $table->string('periode', 7)->unique(); // YYYY-MM, bulan WIB
            $table->unsignedInteger('jumlah_postingan');
            $table->unsignedInteger('jumlah_komentar');
            $table->string('sha256', 64)->nullable();
            $table->timestamp('diunduh_pada')->nullable();
            $table->foreignId('diunduh_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamp('dihapus_pada')->nullable();
            $table->foreignId('dihapus_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('arsip_konten');
    }
};
