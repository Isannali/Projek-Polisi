<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penanda kolaborasi dengan penggiat media sosial atau homeless media (PRD 10.3, bonus +5).
     */
    public function up(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            $table->boolean('kolaborasi_media')->default(false)->after('poin_respons');
        });
    }

    public function down(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            $table->dropColumn('kolaborasi_media');
        });
    }
};
