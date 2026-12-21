<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Versi pertama 2026_12_07_000030 memakai riwayat di detik yang sama dengan titik pertama jejak sebagai level sebelumnya,
 * sehingga menambah perubahan palsu (mis. Sedang ke Rendah). Baris tambahannya dibuang lalu diisi ulang dengan cara yang
 * sudah dibetulkan. Hanya baris berketerangan isian itu yang disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('isu_level_riwayat')->where('alasan', 'Dihitung ulang oleh sistem setelah aturan level diperbarui.')->delete();
        (require database_path('migrations/2026_12_07_000030_isi_riwayat_level_dari_jejak.php'))->up();
    }

    public function down(): void {}
};
