<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Kolom relasi yang sering dicari tetapi belum berindeks (foreign key di Postgres tidak membuat indeks sendiri). */
    private const INDEKS = [
        'tiket' => ['isu_id'],
        'tiket_bukti' => ['tiket_id'],
        'hasil_cek' => ['tiket_id', 'waktu'],
        'tiket_disposisi' => ['tiket_id'],
        'isu' => ['kejadian_id'],
        'kpi_ledger' => ['satuan_id', 'waktu'],
        'notifications' => ['notifiable_type', 'notifiable_id', 'read_at'],
    ];

    public function up(): void
    {
        foreach (self::INDEKS as $tabel => $kolom) {
            if (! Schema::hasIndex($tabel, $kolom)) {
                Schema::table($tabel, fn (Blueprint $table) => $table->index($kolom));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEKS as $tabel => $kolom) {
            if (Schema::hasIndex($tabel, $kolom)) {
                Schema::table($tabel, fn (Blueprint $table) => $table->dropIndex($kolom));
            }
        }
    }
};
