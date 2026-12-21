<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tiket_disposisi_perintah', function (Blueprint $table) {
            $table->boolean('ditambah_penerima')->default(false);
            $table->timestamp('dihapus_pada')->nullable();
        });

        Schema::create('tiket_disposisi_perintah_komentar', function (Blueprint $table) {
            $table->id();
            $table->foreignId('perintah_id')->constrained('tiket_disposisi_perintah')->cascadeOnDelete();
            $table->string('teks', 1000);
            $table->string('penulis', 150)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tiket_disposisi_perintah_komentar');
        Schema::table('tiket_disposisi_perintah', fn (Blueprint $table) => $table->dropColumn(['ditambah_penerima', 'dihapus_pada']));
    }
};
