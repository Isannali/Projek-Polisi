<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catatan eskalasi tiket: aksi manual Command Center dan pengingat otomatis (append-only).
     */
    public function up(): void
    {
        Schema::create('tiket_eskalasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tiket_id')->constrained('tiket');
            $table->string('jenis', 30);
            $table->text('catatan')->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('pengguna');
            $table->timestamp('waktu');
            $table->index(['tiket_id', 'jenis']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tiket_eskalasi');
    }
};
