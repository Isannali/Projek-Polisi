<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Satu baris per siklus pengambilan konten, dengan hasil per sumber (blueprint hlm 17). */
    public function up(): void
    {
        Schema::create('pengambilan_log', function (Blueprint $table) {
            $table->id();
            $table->string('pemicu', 12); // standar | rutin | terjadwal | manual | dataset | lampau
            $table->string('status', 10); // berjalan | berhasil | sebagian | gagal
            $table->timestamp('mulai')->index();
            $table->timestamp('selesai')->nullable();
            $table->unsignedInteger('baru')->default(0);
            $table->unsignedInteger('duplikat')->default(0);
            $table->unsignedInteger('isu')->default(0);
            $table->json('per_platform')->nullable();
            $table->string('galat', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengambilan_log');
    }
};
