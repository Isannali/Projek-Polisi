<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sumber_konten', function (Blueprint $table) {
            $table->json('penilaian_ai')->nullable();
            $table->string('cek_ulang', 20)->nullable();
            $table->boolean('cek_ulang_berubah')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sumber_konten', fn (Blueprint $table) => $table->dropColumn(['penilaian_ai', 'cek_ulang', 'cek_ulang_berubah']));
    }
};
