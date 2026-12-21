<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Lapisan topik: beberapa alert (satu per postingan) yang membahas kejadian yang sama. */
    public function up(): void
    {
        Schema::create('kejadian', function (Blueprint $table) {
            $table->id();
            $table->string('judul', 160);
            $table->timestamp('terakhir_pada')->index();
            $table->timestamps();
        });
        Schema::table('isu', function (Blueprint $table) {
            $table->foreignId('kejadian_id')->nullable()->constrained('kejadian')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('isu', fn (Blueprint $table) => $table->dropConstrainedForeignId('kejadian_id'));
        Schema::dropIfExists('kejadian');
    }
};
