<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // R3 adalah peran Mabes yang mengirim tiket, di bawah Super Admin dan tanpa hak admin; nama yang sudah diubah lewat aplikasi dibiarkan.
        DB::table('peran')->where('kode', 'R3')->where('nama', 'Command Center')->update(['nama' => 'Mabes']);
    }

    public function down(): void
    {
        DB::table('peran')->where('kode', 'R3')->where('nama', 'Mabes')->update(['nama' => 'Command Center']);
    }
};
