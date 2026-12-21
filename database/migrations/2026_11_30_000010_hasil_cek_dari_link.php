<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Penerima link (Polres) bisa mencatat hasil cek tanpa akun; pencatatnya disimpan sebagai nama dan NRP. */
    public function up(): void
    {
        Schema::table('hasil_cek', function (Blueprint $table) {
            $table->foreignId('dicatat_oleh')->nullable()->change();
            $table->foreignId('disposisi_id')->nullable()->constrained('tiket_disposisi')->restrictOnDelete();
            $table->string('nama_pencatat', 120)->nullable();
            $table->string('nrp_pencatat', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hasil_cek', function (Blueprint $table) {
            $table->dropConstrainedForeignId('disposisi_id');
            $table->dropColumn(['nama_pencatat', 'nrp_pencatat']);
        });
    }
};
