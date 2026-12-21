<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tautan langsung ke satu komentar (YouTube, Facebook, X, Threads) supaya pembaca bisa memastikan komentarnya; null = hanya tautan postingan. */
    public function up(): void
    {
        Schema::table('komentar_postingan', function (Blueprint $table) {
            $table->string('tautan', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('komentar_postingan', fn (Blueprint $table) => $table->dropColumn('tautan'));
    }
};
