<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Batas waktu penanganan dijeda saat respond diajukan (Menunggu validasi) dan berhenti saat divalidasi (Tertangani).
 * Selama dijeda `sla_batas_at` kosong dan sisa detiknya disimpan di `sla_sisa_detik` (negatif = sudah lewat), sehingga
 * semua kueri "lewat batas" otomatis melewati respond yang dijeda. Baris lama dikonversi di PHP agar jalan di SQLite dan Postgres.
 */
return new class extends Migration
{
    private const DIJEDA = ['menunggu_validasi', 'tertangani'];

    public function up(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            $table->integer('sla_sisa_detik')->nullable()->after('sla_batas_at');
        });

        DB::table('tiket')->whereIn('status', self::DIJEDA)->whereNotNull('sla_batas_at')->orderBy('id')->each(function ($baris) {
            $jeda = DB::table('tiket_status_log')->where('tiket_id', $baris->id)->where('ke', 'menunggu_validasi')->max('waktu')
                ?? $baris->ditutup_pada ?? now();
            $sisa = Carbon::parse($jeda, 'UTC')->diffInSeconds(Carbon::parse($baris->sla_batas_at, 'UTC'), false);

            DB::table('tiket')->where('id', $baris->id)->update(['sla_sisa_detik' => (int) $sisa, 'sla_batas_at' => null]);
        });
    }

    public function down(): void
    {
        DB::table('tiket')->whereNull('sla_batas_at')->whereNotNull('sla_sisa_detik')->orderBy('id')->each(function ($baris) {
            $dasar = Carbon::parse($baris->ditutup_pada ?? now(), 'UTC');

            DB::table('tiket')->where('id', $baris->id)->update(['sla_batas_at' => $dasar->addSeconds((int) $baris->sla_sisa_detik)->toDateTimeString()]);
        });

        Schema::table('tiket', function (Blueprint $table) {
            $table->dropColumn('sla_sisa_detik');
        });
    }
};
