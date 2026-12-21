<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const LAMA = 'PIC Polsek dan Agen Lapangan';

    private const BARU = 'Penanganan Personil Polsek dan Agen Lapangan';

    public function up(): void
    {
        // Nama peran tersimpan dari label lama; nama yang sudah diubah Super Admin dibiarkan.
        DB::table('peran')->where('kode', 'R8')->where('nama', self::LAMA)->update(['nama' => self::BARU]);
    }

    public function down(): void
    {
        DB::table('peran')->where('kode', 'R8')->where('nama', self::BARU)->update(['nama' => self::LAMA]);
    }
};
