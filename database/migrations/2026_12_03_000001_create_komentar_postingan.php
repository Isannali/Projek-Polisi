<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu baris per komentar yang pernah diambil, supaya hitungan terkumpul tanpa ganda. Nama dan akun
        // pengomentar tidak disimpan; teks hanya disimpan untuk komentar negatif sebagai bukti.
        Schema::create('komentar_postingan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sumber_konten_id')->constrained('sumber_konten')->cascadeOnDelete();
            $table->char('kunci', 40);
            $table->boolean('negatif');
            $table->string('teks', 300)->nullable();
            $table->timestamp('diambil_pada');
            $table->unique(['sumber_konten_id', 'kunci']);
        });

        Schema::table('sumber_konten', function (Blueprint $table) {
            // null = komentar belum pernah terbaca, berbeda dengan 0 komentar negatif.
            $table->unsignedInteger('komentar_negatif')->nullable();
            $table->unsignedInteger('komentar_dicek')->nullable();
            $table->unsignedBigInteger('komentar_jumlah_dicek')->nullable();
            $table->timestamp('komentar_dicek_pada')->nullable();
        });

        Schema::table('metrik_postingan', function (Blueprint $table) {
            $table->unsignedInteger('komentar_negatif')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('komentar_postingan');
        Schema::table('sumber_konten', fn (Blueprint $table) => $table->dropColumn(['komentar_negatif', 'komentar_dicek', 'komentar_jumlah_dicek', 'komentar_dicek_pada']));
        Schema::table('metrik_postingan', fn (Blueprint $table) => $table->dropColumn('komentar_negatif'));
    }
};
