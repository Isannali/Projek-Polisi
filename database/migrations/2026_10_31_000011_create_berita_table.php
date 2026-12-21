<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('berita', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->string('judul', 150);
            $table->string('ringkasan', 255);
            $table->date('tanggal')->nullable();
            $table->string('sumber', 150)->nullable();
            $table->text('isi')->nullable();
            $table->string('foto_path', 255);
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->boolean('tampil')->default(true);
            $table->foreignId('diubah_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamps();

            $table->index(['tampil', 'urutan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('berita');
    }
};
