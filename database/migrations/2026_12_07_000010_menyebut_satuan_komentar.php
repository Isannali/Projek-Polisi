<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Satuan yang di-tag (@handle akun resmi) dalam teks komentar; null = tidak men-tag atau komentar ditulis akun resmi. */
    public function up(): void
    {
        Schema::table('komentar_postingan', function (Blueprint $table) {
            $table->foreignId('menyebut_satuan_id')->nullable()->constrained('satuan')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('komentar_postingan', function (Blueprint $table) {
            $table->dropConstrainedForeignId('menyebut_satuan_id');
        });
    }
};
