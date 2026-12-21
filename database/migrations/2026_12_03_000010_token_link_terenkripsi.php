<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Token link disimpan terenkripsi (APP_KEY) di samping hash-nya, supaya pembuat bisa "Buka link" lagi tanpa membuat link baru.
        Schema::table('tiket_disposisi', function (Blueprint $table) {
            $table->text('token_enkripsi')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tiket_disposisi', fn (Blueprint $table) => $table->dropColumn('token_enkripsi'));
    }
};
