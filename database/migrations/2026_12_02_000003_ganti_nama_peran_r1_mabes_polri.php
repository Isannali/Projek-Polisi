<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const LAMA = 'Super Admin (FlyUp)';

    private const BARU = 'Mabes Polri';

    public function up(): void
    {
        // Nama peran tersimpan dari label lama; nama yang sudah diubah lewat aplikasi dibiarkan.
        DB::table('peran')->where('kode', 'R1')->where('nama', self::LAMA)->update(['nama' => self::BARU]);
    }

    public function down(): void
    {
        DB::table('peran')->where('kode', 'R1')->where('nama', self::BARU)->update(['nama' => self::LAMA]);
    }
};
