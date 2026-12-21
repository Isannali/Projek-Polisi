<?php

use App\Models\MetrikPostingan;
use App\Services\Ews\LevelOtomatis;
use App\Services\Ingesti\KomentarNegatif;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Saring buzzer dihapus: tanda buzzer manual dan penggabungan komentar kembar. Hitungan komentar semua postingan
     * (semua Polda) dihitung ulang tanpa saringan itu, lalu level alert dihitung ulang tanpa notifikasi naik level.
     */
    public function up(): void
    {
        if (Schema::hasTable('komentar_postingan')) {
            $komentar = app(KomentarNegatif::class);
            DB::table('sumber_konten')->whereNotNull('komentar_dicek')->select('id')->chunkById(200, function ($daftar) use ($komentar) {
                foreach ($daftar as $s) {
                    $h = $komentar->hitung($s->id);
                    if ($h['dicek'] === 0) {
                        continue;   // komentarnya sudah diarsipkan: angka lama dipertahankan, sama seperti simpan()
                    }
                    DB::table('sumber_konten')->where('id', $s->id)
                        ->update(['komentar_dicek' => $h['dicek'], 'komentar_negatif' => $h['negatif'], 'komentar_positif' => $h['positif']]);
                    MetrikPostingan::where('sumber_konten_id', $s->id)->latest('id')->first()?->update(['komentar_negatif' => $h['negatif']]);
                }
            });
            try {
                app(LevelOtomatis::class)->terapkanKeSemua(diam: true);
            } catch (Throwable $e) {
                // Gagal hitung ulang level tidak boleh menahan migrasi; pengambilan berikutnya tetap menghitung ulang.
                logger()->warning('Hitung ulang level setelah hapus buzzer gagal: '.$e->getMessage());
            }
        }

        Schema::dropIfExists('akun_buzzer');
    }

    public function down(): void
    {
        // Tabel kosong saja; tanda buzzer lama tidak dipulihkan.
        Schema::create('akun_buzzer', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 30);
            $table->string('akun', 150);
            $table->string('alasan', 300)->nullable();
            $table->foreignId('ditandai_oleh')->nullable()->constrained('pengguna')->nullOnDelete();
            $table->timestamps();
            $table->unique(['platform', 'akun']);
        });
    }
};
