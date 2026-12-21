<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('komentar_postingan', function (Blueprint $table) {
            $table->string('sentimen', 10)->nullable();          // negatif | netral | positif
            $table->string('akun', 150)->nullable();             // handle huruf kecil tanpa @
            $table->foreignId('akun_resmi_satuan_id')->nullable()->constrained('satuan')->nullOnDelete();
            $table->char('teks_sidik', 40)->nullable();          // sha1 teks ternormalisasi: deteksi salin-tempel tanpa menyimpan teks non-negatif
        });

        Schema::table('sumber_konten', function (Blueprint $table) {
            $table->unsignedInteger('komentar_positif')->nullable();
            // Komentar yang dikembalikan (ditagih) layanan pengambilan data untuk postingan ini, seumur pemantauan.
            $table->unsignedInteger('komentar_ditagih')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('komentar_postingan', function (Blueprint $table) {
            $table->dropConstrainedForeignId('akun_resmi_satuan_id');
            $table->dropColumn(['sentimen', 'akun', 'teks_sidik']);
        });
        Schema::table('sumber_konten', fn (Blueprint $table) => $table->dropColumn(['komentar_positif', 'komentar_ditagih']));
    }
};
