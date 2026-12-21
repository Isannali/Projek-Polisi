<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tiket_disposisi_perintah', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disposisi_id')->constrained('tiket_disposisi');
            $table->unsignedSmallInteger('urutan');
            $table->string('teks', 500);
            $table->timestamp('selesai_pada')->nullable();
            $table->string('selesai_oleh', 120)->nullable();
            $table->timestamps();
            $table->index('disposisi_id');
        });

        Schema::table('tiket', function (Blueprint $table) {
            $table->json('saran_disposisi')->nullable();
            $table->timestamp('saran_disposisi_pada')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tiket', fn (Blueprint $table) => $table->dropColumn(['saran_disposisi', 'saran_disposisi_pada']));
        Schema::dropIfExists('tiket_disposisi_perintah');
    }
};
