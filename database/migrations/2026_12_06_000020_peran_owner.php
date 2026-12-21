<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Owner = dasar R1 (semua akses Super Admin), tanpa notifikasi pengambilan data. Kolom kode hanya 4 karakter.
        if (! DB::table('peran')->where('kode', 'OWNR')->exists()) {
            DB::table('peran')->insert(['kode' => 'OWNR', 'nama' => 'Owner', 'dasar' => 'R1', 'hak' => null, 'hanya_lihat' => false]);
        }
    }

    public function down(): void
    {
        $id = DB::table('peran')->where('kode', 'OWNR')->value('id');

        if ($id && ! DB::table('pengguna_peran')->where('peran_id', $id)->exists()) {
            DB::table('peran')->where('id', $id)->delete();
        }
    }
};
