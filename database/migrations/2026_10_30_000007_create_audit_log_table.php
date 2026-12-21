<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit log (A5 bagian 7). Append-only.
     */
    public function up(): void
    {
        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengguna_id')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->string('aksi', 60);
            $table->string('entitas', 60);
            $table->unsignedBigInteger('entitas_id')->nullable();
            $table->json('sebelum')->nullable();
            $table->json('sesudah')->nullable();
            $table->string('alamat_ip', 45)->nullable();
            $table->timestamp('waktu');
            $table->index(['entitas', 'entitas_id']);
            $table->index(['pengguna_id', 'waktu']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
    }
};
