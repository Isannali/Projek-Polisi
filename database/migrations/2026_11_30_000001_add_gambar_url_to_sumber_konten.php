<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sumber_konten', function (Blueprint $table) {
            // Sampul atau gambar postingan dari layanan pengambilan data. Tautan CDN platform bisa kedaluwarsa; diperbarui saat konten terambil lagi.
            $table->string('gambar_url', 2048)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sumber_konten', function (Blueprint $table) {
            $table->dropColumn('gambar_url');
        });
    }
};
