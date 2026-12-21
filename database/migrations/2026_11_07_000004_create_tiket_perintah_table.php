<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Perintah Piket Polres kepada Piket Fungsi untuk memastikan kebenaran isu atau memberi respons (PRD R6).
     */
    public function up(): void
    {
        Schema::create('tiket_perintah', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tiket_id')->constrained('tiket')->cascadeOnDelete();
            $table->foreignId('dari_pengguna_id')->constrained('pengguna');
            $table->string('fungsi', 40);
            $table->text('instruksi');
            $table->dateTime('selesai_pada')->nullable();
            $table->timestamps();
            $table->index(['tiket_id', 'fungsi']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tiket_perintah');
    }
};
