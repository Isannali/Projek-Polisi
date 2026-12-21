<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tiket_bukti', function (Blueprint $table) {
            // Isi komentar balasan yang dikirim penerima link, supaya terbaca bersama tangkapan layarnya.
            $table->text('komentar')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tiket_bukti', function (Blueprint $table) {
            $table->dropColumn('komentar');
        });
    }
};
