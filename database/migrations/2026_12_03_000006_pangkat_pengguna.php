<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pangkat operator (notulen 1 Desember 2026), contoh AKP atau Bripka. Boleh kosong untuk akun lama dan PNS.
        Schema::table('pengguna', fn (Blueprint $table) => $table->string('pangkat', 60)->nullable()->after('nama'));
    }

    public function down(): void
    {
        Schema::table('pengguna', fn (Blueprint $table) => $table->dropColumn('pangkat'));
    }
};
