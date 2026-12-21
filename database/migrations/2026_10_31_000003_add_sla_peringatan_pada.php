<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penanda bahwa pengingat batas waktu sudah dikirim (PRD bagian 11.2 poin 9), supaya tidak berulang.
     */
    public function up(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            $table->timestamp('sla_peringatan_pada')->nullable()->after('sla_batas_at');
        });
    }

    public function down(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            $table->dropColumn('sla_peringatan_pada');
        });
    }
};
