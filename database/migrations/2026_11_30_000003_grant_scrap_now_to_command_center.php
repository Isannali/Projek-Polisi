<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Peran dengan matriks hak tersimpan tidak otomatis menerima hak bawaan yang baru.
        foreach (DB::table('peran')->where('dasar', 'R3')->whereNotNull('hak')->get(['id', 'hak']) as $peran) {
            $hak = json_decode($peran->hak, true) ?: [];
            DB::table('peran')->where('id', $peran->id)->update([
                'hak' => json_encode(array_values(array_unique([...$hak, 'ingest.scrap_now']))),
            ]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('peran')->where('dasar', 'R3')->whereNotNull('hak')->get(['id', 'hak']) as $peran) {
            $hak = json_decode($peran->hak, true) ?: [];
            DB::table('peran')->where('id', $peran->id)->update([
                'hak' => json_encode(array_values(array_diff($hak, ['ingest.scrap_now']))),
            ]);
        }
    }
};
