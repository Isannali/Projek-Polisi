<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Disposisi tiket ke beberapa penerima. Tiap penerima membuka link ber-PIN tanpa akun, jadi bukti dan
     * log status dari jalur itu tidak punya pengguna.
     */
    public function up(): void
    {
        Schema::create('tiket_disposisi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tiket_id')->constrained('tiket')->restrictOnDelete();
            $table->foreignId('satuan_id')->constrained('satuan')->restrictOnDelete();
            $table->string('bagian', 80)->nullable();
            $table->string('instruksi', 1000)->nullable();
            $table->string('token_hash', 64)->unique();
            $table->string('pin_hash');
            $table->timestamp('kedaluwarsa_pada');
            $table->timestamp('dicabut_pada')->nullable();
            $table->unsignedTinyInteger('percobaan_pin')->default(0);
            $table->timestamp('terkunci_sampai')->nullable();
            $table->timestamp('dibuka_pada')->nullable();
            $table->string('nama_petugas', 120)->nullable();
            $table->string('nrp', 30)->nullable();
            $table->foreignId('dibuat_oleh')->constrained('pengguna')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::table('tiket_bukti', function (Blueprint $table) {
            $table->unsignedBigInteger('diunggah_oleh')->nullable()->change();
            $table->foreignId('disposisi_id')->nullable()->constrained('tiket_disposisi')->restrictOnDelete();
            $table->string('nama_pengunggah', 120)->nullable();
            $table->string('nrp_pengunggah', 30)->nullable();
        });

        Schema::table('tiket_status_log', function (Blueprint $table) {
            $table->unsignedBigInteger('oleh_pengguna_id')->nullable()->change();
        });

        // Peran yang haknya sudah diubah Super Admin tidak memakai bawaan: tambahkan hak baru ke R4–R6.
        foreach (DB::table('peran')->whereIn('dasar', ['R4', 'R5', 'R6'])->whereNotNull('hak')->get(['id', 'hak']) as $peran) {
            $hak = json_decode($peran->hak, true) ?: [];
            DB::table('peran')->where('id', $peran->id)->update(['hak' => json_encode(array_values(array_unique([...$hak, 'tiket.disposisi'])))]);
        }
    }

    public function down(): void
    {
        Schema::table('tiket_bukti', function (Blueprint $table) {
            $table->dropConstrainedForeignId('disposisi_id');
            $table->dropColumn(['nama_pengunggah', 'nrp_pengunggah']);
        });
        Schema::dropIfExists('tiket_disposisi');
    }
};
