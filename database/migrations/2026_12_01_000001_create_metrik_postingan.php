<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Riwayat angka satu postingan dari pengecekan ulang lewat tautan (pantau viral). */
    public function up(): void
    {
        Schema::create('metrik_postingan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sumber_konten_id')->constrained('sumber_konten')->cascadeOnDelete();
            $table->timestamp('diambil_pada');
            $table->unsignedBigInteger('impresi')->nullable();
            $table->unsignedBigInteger('engagement')->default(0);
            $table->boolean('lonjakan')->default(false);
            $table->index(['sumber_konten_id', 'diambil_pada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('metrik_postingan');
    }
};
