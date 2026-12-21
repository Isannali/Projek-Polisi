<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fitur masuk lewat QR dihapus (web, API, dan aplikasi Android), jadi tabelnya ikut dibuang.
     */
    public function up(): void
    {
        Schema::dropIfExists('login_qr');
    }

    /** Skema sama dengan 2026_11_07_000002_create_login_qr_table. */
    public function down(): void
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
};
