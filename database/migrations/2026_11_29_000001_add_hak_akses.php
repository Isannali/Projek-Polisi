<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('peran', function (Blueprint $table) {
            // Peran dasar R1–R10 menentukan cakupan data. Peran bawaan: sama dengan kodenya.
            $table->string('dasar', 4)->nullable();
            // Null berarti memakai hak bawaan peran dasar.
            $table->json('hak')->nullable();
        });

        DB::table('peran')->update(['dasar' => DB::raw('kode')]);

        Schema::create('pengguna_hak', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengguna_id')->constrained('pengguna')->cascadeOnDelete();
            $table->string('hak', 60);
            $table->boolean('diizinkan');
            $table->unique(['pengguna_id', 'hak']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengguna_hak');
        Schema::table('peran', fn (Blueprint $table) => $table->dropColumn(['dasar', 'hak']));
    }
};
