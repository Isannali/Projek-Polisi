<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Penanda bahwa Command Center sudah diingatkan soal peringatan dini yang melewati batas tanpa tiket, supaya tidak berulang. */
    public function up(): void
    {
        Schema::table('isu', function (Blueprint $table) {
            $table->timestamp('tiket_peringatan_pada')->nullable()->after('diverifikasi_pada');
        });
    }

    public function down(): void
    {
        Schema::table('isu', function (Blueprint $table) {
            $table->dropColumn('tiket_peringatan_pada');
        });
    }
};
