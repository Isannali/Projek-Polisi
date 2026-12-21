<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nomor WA satuan (Polsek) yang boleh mengirim laporan. Pesan dari nomor lain tidak disimpan.
        Schema::create('wa_nomor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('satuan_id')->constrained('satuan');
            $table->string('nomor', 16)->unique(); // format 62xxxxxxxxxx
            $table->string('label', 80)->nullable();
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });

        Schema::create('wa_pesan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wa_nomor_id')->constrained('wa_nomor');
            $table->string('id_eksternal', 100)->nullable()->unique(); // id pesan dari penyedia, agar kiriman ulang tidak ganda
            $table->text('isi');
            $table->timestamp('diterima_pada')->index();
            $table->foreignId('tiket_id')->nullable()->constrained('tiket')->nullOnDelete();
            $table->foreignId('dilekatkan_oleh')->nullable()->constrained('pengguna')->nullOnDelete(); // kosong = otomatis
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_pesan');
        Schema::dropIfExists('wa_nomor');
    }
};
