<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Polda menyatakan tiket bukan wilayahnya dan mengembalikannya ke Mabes (notulen 2 Desember 2026).
        Schema::table('tiket', function (Blueprint $table) {
            $table->timestamp('minta_alih_pada')->nullable();
            $table->foreignId('minta_alih_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->foreignId('minta_alih_usul_id')->nullable()->constrained('satuan')->nullOnDelete();
            $table->text('minta_alih_alasan')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            $table->dropConstrainedForeignId('minta_alih_oleh');
            $table->dropConstrainedForeignId('minta_alih_usul_id');
            $table->dropColumn(['minta_alih_pada', 'minta_alih_alasan']);
        });
    }
};
