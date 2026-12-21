<?php

use App\Models\Satuan;
use Database\Seeders\AkunMedsosSatuanSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Akun media sosial resmi tiap satuan, diedit di Master data; postingan yang menyebut akun ini ikut ditarik. */
    public function up(): void
    {
        Schema::create('akun_medsos_satuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('satuan_id')->constrained('satuan')->cascadeOnDelete();
            $table->string('platform', 20);
            $table->string('handle', 100);
            $table->timestamps();
            $table->unique(['platform', 'handle']);
        });

        // Produksi sudah punya semua satuan: daftar lama di config diimpor sekali. Database baru belum punya Mabes: tidak ada yang diimpor.
        if (Satuan::query()->where('kode', 'MABES')->where('jenis', 'mabes')->exists()) {
            (new AkunMedsosSatuanSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('akun_medsos_satuan');
    }
};
