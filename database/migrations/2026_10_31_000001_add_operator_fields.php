<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Topik kata kunci (PRD 7.1 kelompok), verifikasi Operator pada isu (PRD bagian 5 fase 3),
     * dan jenis mention (tag, reply) dari fase 1.3.
     */
    public function up(): void
    {
        Schema::table('kata_kunci', function (Blueprint $table) {
            $table->string('topik', 60)->default('umum')->after('kata');
        });

        Schema::table('isu', function (Blueprint $table) {
            $table->string('status_verifikasi', 20)->default('menunggu')->after('level');
            $table->text('catatan_awal')->nullable();
            $table->text('rekomendasi_awal')->nullable();
            $table->text('alasan_tidak_relevan')->nullable();
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamp('diverifikasi_pada')->nullable();
            $table->index(['status_verifikasi', 'level']);
        });

        Schema::create('rekap_bulanan', function (Blueprint $table) {
            $table->id();
            $table->char('periode', 7);
            $table->foreignId('satuan_id')->nullable()->constrained('satuan')->nullOnDelete();
            $table->string('berkas_path', 255)->nullable();
            $table->string('sha256', 64)->nullable();
            $table->json('ringkasan');
            $table->foreignId('dibuat_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamp('dibuat_pada');
            $table->unique(['periode', 'satuan_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rekap_bulanan');
        Schema::table('isu', function (Blueprint $table) {
            $table->dropIndex(['status_verifikasi', 'level']);
            $table->dropConstrainedForeignId('diverifikasi_oleh');
            $table->dropColumn(['status_verifikasi', 'catatan_awal', 'rekomendasi_awal', 'alasan_tidak_relevan', 'diverifikasi_pada']);
        });
        Schema::table('kata_kunci', function (Blueprint $table) {
            $table->dropColumn('topik');
        });
    }
};
