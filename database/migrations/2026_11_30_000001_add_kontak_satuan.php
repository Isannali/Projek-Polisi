<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Lokasi kantor dan nomor telepon piket satuan, dipakai saat mengirim link penanganan. */
    public function up(): void
    {
        Schema::table('satuan', function (Blueprint $table) {
            $table->string('alamat', 255)->nullable()->after('bujur');
            $table->string('telepon', 20)->nullable()->after('alamat');
        });
    }

    public function down(): void
    {
        Schema::table('satuan', function (Blueprint $table) {
            $table->dropColumn(['alamat', 'telepon']);
        });
    }
};
