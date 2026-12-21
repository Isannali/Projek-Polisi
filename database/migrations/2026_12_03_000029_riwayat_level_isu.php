<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tiap perubahan level alert dicatat, supaya alert yang turun dari Kritis tetap terlihat pernah Kritis (3 Desember 2026). */
    public function up(): void
    {
        Schema::create('isu_level_riwayat', function (Blueprint $table) {
            $table->id();
            $table->foreignId('isu_id')->constrained('isu')->cascadeOnDelete();
            $table->string('dari', 10);
            $table->string('ke', 10);
            $table->timestamp('dicatat_pada');
            $table->index(['isu_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('isu_level_riwayat');
    }
};
