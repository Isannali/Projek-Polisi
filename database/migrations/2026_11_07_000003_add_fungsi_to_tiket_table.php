<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            // Fungsi penanganan di Polres (slide alur langkah 5). Diisi otomatis dari topik isu, bisa diubah Piket SPKT.
            $table->string('fungsi', 40)->nullable()->after('satuan_tujuan_id');
        });
    }

    public function down(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            $table->dropColumn('fungsi');
        });
    }
};
