<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // R1 satu-satunya peran dengan semua hak; peran Mabes lain tidak, jadi namanya Super Admin, bukan Mabes Polri.
        DB::table('peran')->where('kode', 'R1')->where('nama', 'Mabes Polri')->update(['nama' => 'Super Admin']);
    }

    public function down(): void
    {
        DB::table('peran')->where('kode', 'R1')->where('nama', 'Super Admin')->update(['nama' => 'Mabes Polri']);
    }
};
