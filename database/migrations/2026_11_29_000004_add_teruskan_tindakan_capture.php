<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Link turunan (satuan ke fungsi), jenis tindakan pada bukti penyelesaian, dan capture postingan sumber. */
    public function up(): void
    {
        Schema::table('tiket_disposisi', function (Blueprint $table) {
            $table->foreignId('induk_id')->nullable()->constrained('tiket_disposisi')->restrictOnDelete();
        });
        Schema::table('tiket_bukti', fn (Blueprint $table) => $table->string('tindakan', 40)->nullable());
        Schema::table('tiket', fn (Blueprint $table) => $table->string('capture_path')->nullable());
    }

    public function down(): void
    {
        Schema::table('tiket', fn (Blueprint $table) => $table->dropColumn('capture_path'));
        Schema::table('tiket_bukti', fn (Blueprint $table) => $table->dropColumn('tindakan'));
        Schema::table('tiket_disposisi', fn (Blueprint $table) => $table->dropConstrainedForeignId('induk_id'));
    }
};
