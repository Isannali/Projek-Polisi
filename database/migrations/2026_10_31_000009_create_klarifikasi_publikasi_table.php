<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Publikasi klarifikasi hoaks per kanal akun resmi (PRD revisi, jalur hoaks).
     */
    public function up(): void
    {
        Schema::create('klarifikasi_publikasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('klarifikasi_id')->constrained('klarifikasi_hoaks')->cascadeOnDelete();
            $table->string('kanal', 30);
            $table->string('tautan', 500)->nullable();
            $table->timestamp('tayang_pada')->nullable();
            $table->unsignedBigInteger('jangkauan')->nullable();
            $table->timestamps();
            $table->unique(['klarifikasi_id', 'kanal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('klarifikasi_publikasi');
    }
};
