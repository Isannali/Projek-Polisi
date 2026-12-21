<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Koordinat satuan untuk penanda peta (OpenStreetMap). Nilai awal perkiraan, perlu verifikasi Mabes.
     */
    private const KOORDINAT = [
        'MABES' => [-6.2436, 106.8166],
        'JATIM' => [-7.3166, 112.7293],
        'SURABAYA' => [-7.2620, 112.7385],
        'SURABAYA-TEGALSARI' => [-7.2615, 112.7390],
    ];

    public function up(): void
    {
        Schema::table('satuan', function (Blueprint $table) {
            $table->decimal('lintang', 9, 6)->nullable()->after('kode');
            $table->decimal('bujur', 9, 6)->nullable()->after('lintang');
        });

        foreach (self::KOORDINAT as $kode => [$lintang, $bujur]) {
            DB::table('satuan')->where('kode', $kode)->update(['lintang' => $lintang, 'bujur' => $bujur]);
        }
    }

    public function down(): void
    {
        Schema::table('satuan', function (Blueprint $table) {
            $table->dropColumn(['lintang', 'bujur']);
        });
    }
};
