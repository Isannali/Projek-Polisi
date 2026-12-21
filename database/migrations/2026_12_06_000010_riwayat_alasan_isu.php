<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Klien 6 Desember 2026: detail dan log alasan sebuah berita berubah status atau level. */
    public function up(): void
    {
        Schema::table('isu_level_riwayat', function (Blueprint $table) {
            $table->string('alasan', 300)->nullable();
        });

        Schema::create('isu_status_riwayat', function (Blueprint $table) {
            $table->id();
            $table->foreignId('isu_id')->constrained('isu')->cascadeOnDelete();
            $table->string('dari', 20)->nullable();
            $table->string('ke', 20);
            $table->string('alasan', 300)->nullable();
            $table->foreignId('oleh_id')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamp('dicatat_pada');
            $table->index(['isu_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('isu_status_riwayat');
        Schema::table('isu_level_riwayat', fn (Blueprint $table) => $table->dropColumn('alasan'));
    }
};
