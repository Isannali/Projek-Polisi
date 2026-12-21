<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            // Tiket induk untuk status Duplikat: tiket yang sudah menangani laporan yang sama.
            $table->foreignId('tiket_induk_id')->nullable()->constrained('tiket')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tiket_induk_id');
        });
    }
};
