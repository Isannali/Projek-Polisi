<?php

use App\Models\Satuan;
use Database\Seeders\MasterSatuanSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Titik perkiraan Polres semua Polda (database/data/koordinat_satuan.php); seeder hanya mengisi yang kosong.
        (new MasterSatuanSeeder)->run();

        // Satuan di luar daftar itu (buatan admin) mengikuti titik induknya, supaya tidak ada satuan tanpa titik di peta.
        // Diurutkan menurut path: induk selalu terisi lebih dulu daripada anaknya.
        foreach (Satuan::whereNull('lintang')->orderBy('path')->get() as $satuan) {
            $induk = Satuan::find($satuan->parent_id);
            if ($induk?->lintang !== null) {
                $satuan->update(['lintang' => $induk->lintang, 'bujur' => $induk->bujur]);
            }
        }
    }

    public function down(): void
    {
        // Pengisian data, bukan skema: tidak ada yang dibatalkan.
    }
};
