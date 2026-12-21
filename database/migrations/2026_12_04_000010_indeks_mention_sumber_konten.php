<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Peta dengan saringan platform mencari alert lewat postingan (sumber_konten_id). Indeks unik mention diawali
     * isu_id sehingga tidak bisa dipakai ke arah itu; uji 4.669 alert: 850 ms menjadi 3 ms per hitungan.
     */
    public function up(): void
    {
        Schema::table('mention', function (Blueprint $table) {
            $table->index('sumber_konten_id');
        });
    }

    public function down(): void
    {
        Schema::table('mention', function (Blueprint $table) {
            $table->dropIndex(['sumber_konten_id']);
        });
    }
};
