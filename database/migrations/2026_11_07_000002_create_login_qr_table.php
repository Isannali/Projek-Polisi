<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permintaan masuk lewat QR. Token acak tidak pernah disimpan; yang tersimpan hanya hash SHA-256-nya.
     */
    public function up(): void
    {
        Schema::create('login_qr', function (Blueprint $table) {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('pengguna_id')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->string('status', 12)->default('menunggu');
            $table->timestamp('kadaluarsa_pada');
            $table->timestamps();

            $table->index(['status', 'kadaluarsa_pada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_qr');
    }
};
