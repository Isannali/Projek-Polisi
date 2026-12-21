<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Lapisan di atas kasus: beberapa kasus yang serupa atau sewilayah diringkas jadi satu topik besar (mis. "Kerusuhan di Papua"). */
    public function up(): void
    {
        Schema::create('topik_besar', function (Blueprint $table) {
            $table->id();
            $table->string('judul', 160);
            $table->string('label', 60)->nullable();
            $table->timestamp('terakhir_pada')->index();
            $table->timestamps();
        });
        Schema::table('kejadian', function (Blueprint $table) {
            $table->foreignId('topik_besar_id')->nullable()->index()->constrained('topik_besar')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('kejadian', function (Blueprint $table) {
            $table->dropConstrainedForeignId('topik_besar_id');
        });
        Schema::dropIfExists('topik_besar');
    }
};
