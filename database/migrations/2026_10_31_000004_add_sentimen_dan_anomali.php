<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sentimen per konten (PRD bagian 5 fase 1.4 dan 12 poin 8) dan penanda lonjakan isu.
     */
    public function up(): void
    {
        Schema::table('sumber_konten', function (Blueprint $table) {
            $table->string('sentimen', 10)->nullable()->after('teks');
            $table->smallInteger('skor_sentimen')->default(0)->after('sentimen');
            $table->index(['sentimen', 'diambil_pada']);
        });

        Schema::table('isu', function (Blueprint $table) {
            $table->timestamp('anomali_pada')->nullable()->after('dihitung_pada');
        });
    }

    public function down(): void
    {
        Schema::table('isu', function (Blueprint $table) {
            $table->dropColumn('anomali_pada');
        });

        Schema::table('sumber_konten', function (Blueprint $table) {
            $table->dropIndex(['sentimen', 'diambil_pada']);
            $table->dropColumn(['sentimen', 'skor_sentimen']);
        });
    }
};
