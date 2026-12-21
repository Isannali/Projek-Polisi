<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Taksonomi dan entitas per konten (PRD bagian 5 fase 1.2): label topik dari kata kunci,
     * entitas organisasi dan lokasi dari leksikon.
     */
    public function up(): void
    {
        Schema::table('sumber_konten', function (Blueprint $table) {
            $table->string('topik', 60)->nullable()->after('skor_sentimen');
            $table->json('entitas')->nullable()->after('topik');
        });
    }

    public function down(): void
    {
        Schema::table('sumber_konten', function (Blueprint $table) {
            $table->dropColumn(['topik', 'entitas']);
        });
    }
};
