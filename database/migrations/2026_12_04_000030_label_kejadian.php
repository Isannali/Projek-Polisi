<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Kata kunci pendek topik dari autonomus (mis. "kerusuhan Kendari"); null = belum ada, tampilan memakai turunan judul. */
    public function up(): void
    {
        Schema::table('kejadian', function (Blueprint $table) {
            $table->string('label', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('kejadian', fn (Blueprint $table) => $table->dropColumn('label'));
    }
};
