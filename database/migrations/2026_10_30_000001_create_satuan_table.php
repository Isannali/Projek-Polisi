<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hierarki satuan (A5 bagian 2). `path` berisi id leluhur dan diri sendiri, dipisah "/",
     * sehingga cakupan turunan dihitung tanpa rekursi.
     */
    public function up(): void
    {
        Schema::create('satuan', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 20);
            $table->string('nama', 120);
            $table->string('kode', 20)->unique();
            $table->foreignId('parent_id')->nullable()->constrained('satuan')->restrictOnDelete();
            $table->string('path', 255)->index();
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('satuan');
    }
};
