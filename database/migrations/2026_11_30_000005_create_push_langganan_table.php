<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Langganan Web Push per peramban, supaya notifikasi tetap muncul saat tab di latar atau ditutup. */
    public function up(): void
    {
        Schema::create('push_langganan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengguna_id')->constrained('pengguna')->cascadeOnDelete();
            $table->string('endpoint', 500)->unique();
            $table->string('p256dh', 200);
            $table->string('auth', 100);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_langganan');
    }
};
