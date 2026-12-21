<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sumber_konten', function (Blueprint $table) {
            $table->boolean('impresi_tersedia')->default(false)->after('impresi');
            $table->unsignedBigInteger('jumlah_repost')->nullable()->after('jumlah_komentar');
        });
        DB::table('sumber_konten')->where('impresi', '>', 0)->update(['impresi_tersedia' => true]);
    }

    public function down(): void
    {
        Schema::table('sumber_konten', function (Blueprint $table) {
            $table->dropColumn(['jumlah_repost', 'impresi_tersedia']);
        });
    }
};
