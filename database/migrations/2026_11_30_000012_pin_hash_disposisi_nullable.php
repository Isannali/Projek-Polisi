<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Link penanganan tidak lagi memakai PIN; token acak adalah satu-satunya kredensial. */
    public function up(): void
    {
        Schema::table('tiket_disposisi', fn (Blueprint $table) => $table->string('pin_hash')->nullable()->change());
    }

    public function down(): void
    {
        // Baris baru tidak punya pin_hash, jadi kolom tidak dikembalikan menjadi wajib diisi.
    }
};
