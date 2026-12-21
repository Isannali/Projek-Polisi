<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keamanan akun (PRD bagian 13.2): batas percobaan login dan kata sandi yang wajib diganti.
     */
    public function up(): void
    {
        Schema::table('pengguna', function (Blueprint $table) {
            $table->unsignedSmallInteger('gagal_login')->default(0);
            $table->timestamp('terkunci_sampai')->nullable();
            $table->boolean('harus_ganti_sandi')->default(true);
            $table->timestamp('sandi_diganti_pada')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pengguna', function (Blueprint $table) {
            $table->dropColumn(['gagal_login', 'terkunci_sampai', 'harus_ganti_sandi', 'sandi_diganti_pada']);
        });
    }
};
