<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ledger poin KPI (blueprint hlm 7 dan 16): satu baris per penutupan, pembukaan ulang menambah
     * baris pembalikan. Riwayat tidak pernah ditimpa.
     */
    public function up(): void
    {
        Schema::table('tiket', function (Blueprint $table) {
            // Diisi saat tiket dialihkan ke satuan lain; jam KPI satuan baru mulai dari sini.
            $table->timestamp('dialihkan_pada')->nullable();
        });

        Schema::create('kpi_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tiket_id')->constrained('tiket')->restrictOnDelete();
            $table->foreignId('satuan_id')->constrained('satuan')->restrictOnDelete();
            $table->unsignedInteger('urutan_tutup');
            $table->string('jenis', 12); // poin | pembalikan
            $table->string('versi_kebijakan', 40);
            $table->timestamp('ditugaskan_pada');
            $table->timestamp('diterima_pada')->nullable();
            $table->timestamp('bukti_pada')->nullable();
            $table->timestamp('ditutup_pada');
            $table->unsignedBigInteger('durasi_detik');
            $table->smallInteger('poin');
            $table->foreignId('oleh_pengguna_id')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamp('waktu');
            $table->unique(['tiket_id', 'urutan_tutup', 'jenis']);
        });

        // Poin yang sudah ada dicatat apa adanya dengan versi aturan lama; tidak dihitung ulang.
        DB::table('tiket')->whereNotNull('poin_respons')->whereNotNull('ditutup_pada')->orderBy('id')
            ->chunkById(200, function ($daftar) {
                foreach ($daftar as $tiket) {
                    $ditugaskan = DB::table('tiket_status_log')->where('tiket_id', $tiket->id)->where('ke', 'terkirim')->orderBy('id')->value('waktu')
                        ?? $tiket->created_at;
                    DB::table('kpi_ledger')->insert([
                        'tiket_id' => $tiket->id,
                        'satuan_id' => $tiket->satuan_tujuan_id,
                        'urutan_tutup' => 1,
                        'jenis' => 'poin',
                        'versi_kebijakan' => 'prd-10.3',
                        'ditugaskan_pada' => $ditugaskan,
                        'bukti_pada' => DB::table('tiket_bukti')->where('tiket_id', $tiket->id)->min('waktu'),
                        'ditutup_pada' => $tiket->ditutup_pada,
                        'durasi_detik' => max(0, strtotime($tiket->ditutup_pada) - strtotime($ditugaskan)),
                        'poin' => $tiket->poin_respons,
                        'oleh_pengguna_id' => $tiket->ditutup_oleh,
                        'waktu' => $tiket->ditutup_pada,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_ledger');
        Schema::table('tiket', fn (Blueprint $table) => $table->dropColumn('dialihkan_pada'));
    }
};
