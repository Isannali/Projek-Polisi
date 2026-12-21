<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penanganan dua tahap: bukti respons awal dan bukti penyelesaian, masing-masing berpoin.
     * `poin_respons` dibuat bertanda karena poin bisa minus.
     */
    public function up(): void
    {
        Schema::table('tiket_bukti', function (Blueprint $table) {
            $table->string('tahap', 20)->default('respons');
        });

        Schema::table('tiket', function (Blueprint $table) {
            $table->smallInteger('poin_respons')->nullable()->change();
            $table->smallInteger('poin_penyelesaian')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tiket', fn (Blueprint $table) => $table->dropColumn('poin_penyelesaian'));
        Schema::table('tiket_bukti', fn (Blueprint $table) => $table->dropColumn('tahap'));
    }
};
