<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Jejak level dan skor tiap alert untuk menu Penunjang keputusan. Alert yang sudah ada diberi titik awal: levelnya saat migrasi. */
    public function up(): void
    {
        Schema::create('isu_level_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('isu_id')->constrained('isu')->cascadeOnDelete();
            $table->string('level', 10);
            $table->float('skor')->default(0);
            $table->timestamp('pada')->index();
            $table->index(['isu_id', 'pada']);
        });

        DB::table('isu_level_log')->insertUsing(['isu_id', 'level', 'skor', 'pada'],
            DB::table('isu')->selectRaw('id, level, coalesce(skor, 0), ?', [now()]));
    }

    public function down(): void
    {
        Schema::dropIfExists('isu_level_log');
    }
};
