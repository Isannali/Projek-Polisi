<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Satu satuan boleh punya banyak kontak WhatsApp bernama; salah satunya bertanda utama (piket) dan tersalin ke satuan.telepon. */
    public function up(): void
    {
        Schema::table('kontak_satuan', function (Blueprint $table) {
            $table->dropUnique(['satuan_id', 'bagian']);
        });
        Schema::table('kontak_satuan', function (Blueprint $table) {
            $table->string('nama', 80)->nullable()->after('satuan_id');
            $table->boolean('utama')->default(false)->after('telepon');
            $table->string('bagian', 80)->nullable()->change();
        });

        $this->backfill();
    }

    /** Dipisah supaya bisa diuji sendiri. */
    public function backfill(): void
    {
        $nomor = fn (?string $t) => ($a = preg_replace('/\D/', '', (string) $t)) === '' ? null : (str_starts_with($a, '0') ? '62'.substr($a, 1) : $a);
        foreach (DB::table('satuan')->whereNotNull('telepon')->where('telepon', '!=', '')->get(['id', 'telepon']) as $satuan) {
            $ada = DB::table('kontak_satuan')->where('satuan_id', $satuan->id)->get()
                ->first(fn ($k) => $nomor($k->telepon) !== null && $nomor($k->telepon) === $nomor($satuan->telepon));
            if ($ada) {
                DB::table('kontak_satuan')->where('id', $ada->id)->update(['utama' => true]);
            } else {
                DB::table('kontak_satuan')->insert(['satuan_id' => $satuan->id, 'nama' => null, 'bagian' => null, 'telepon' => $satuan->telepon, 'utama' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        DB::table('kontak_satuan')->whereNull('bagian')->delete();
        Schema::table('kontak_satuan', function (Blueprint $table) {
            $table->dropColumn(['nama', 'utama']);
            $table->string('bagian', 80)->nullable(false)->change();
            $table->unique(['satuan_id', 'bagian']);
        });
    }
};
