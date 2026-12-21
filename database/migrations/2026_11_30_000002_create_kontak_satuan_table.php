<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Kontak per bagian di satuan (Satreskrim, Bidpropam, Unit PPA, dan lainnya), diisi dari Master Data. */
    public function up(): void
    {
        Schema::create('kontak_satuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('satuan_id')->constrained('satuan')->cascadeOnDelete();
            $table->string('bagian', 80);
            $table->string('telepon', 20);
            $table->timestamps();
            $table->unique(['satuan_id', 'bagian']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kontak_satuan');
    }
};
