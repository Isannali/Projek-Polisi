<?php

use App\Services\Ingesti\KlasifikasiAi;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kejadian berjudul jawaban pencocokan ("Tidak ada kejadian yang cocok") bukan kejadian nyata: postingan yang tidak
 * berhubungan ikut tergabung di dalamnya. Alertnya dilepas agar tampil dengan judulnya sendiri, lalu kejadiannya dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        $salah = DB::table('kejadian')->pluck('judul', 'id')->filter(fn ($judul) => KlasifikasiAi::bukanJudulKejadian((string) $judul))->keys();

        foreach ($salah->chunk(500) as $id) {
            DB::table('isu')->whereIn('kejadian_id', $id->all())->update(['kejadian_id' => null]);
            DB::table('kejadian')->whereIn('id', $id->all())->delete();
        }
    }

    public function down(): void {}
};
