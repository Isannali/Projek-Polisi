<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Draf klarifikasi hoaks dari Humas (Piket Fungsi, R7) untuk tiket hasil cek hoax.
     */
    public function up(): void
    {
        Schema::create('klarifikasi_hoaks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tiket_id')->unique()->constrained('tiket');
            $table->string('judul', 200);
            $table->text('fakta');
            $table->string('status', 20)->default('draf');
            $table->foreignId('diubah_oleh')->constrained('pengguna');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('klarifikasi_hoaks');
    }
};
