<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Klarifikasi lama yang belum punya kanal sama sekali (selain SENLERT) diberi enam kanal bawaan. */
return new class extends Migration
{
    public function up(): void
    {
        $bawaan = ['Instagram', 'Facebook', 'X', 'TikTok', 'YouTube', 'Threads'];
        $ada = DB::table('klarifikasi_publikasi')->where('kanal', '!=', 'SENLERT')->pluck('klarifikasi_id')->unique()->all();

        foreach (DB::table('klarifikasi_hoaks')->whereNotIn('id', $ada)->pluck('id') as $id) {
            DB::table('klarifikasi_publikasi')->insert(array_map(
                fn (string $kanal) => ['klarifikasi_id' => $id, 'kanal' => $kanal, 'created_at' => now(), 'updated_at' => now()],
                $bawaan,
            ));
        }
    }

    // Tidak bisa membedakan baris bawaan dari isian pengguna, jadi tidak dibalik.
    public function down(): void {}
};
