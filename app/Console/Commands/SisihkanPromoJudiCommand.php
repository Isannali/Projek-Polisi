<?php

namespace App\Console\Commands;

use App\Models\SumberKonten;
use App\Services\Isu\IsuService;
use App\Services\Teks\PromoJudi;
use Illuminate\Console\Command;

/**
 * Menyisihkan alert lama yang seluruh postingannya promosi judi online (jargon slot gacor atau dinilai autonomus
 * sebagai promosi dan bukan berita penindakan), supaya antrean berisi suara warga. Pasangan saringan PromoJudi saat pengambilan untuk data yang
 * sudah terlanjur masuk. Alert bertiket atau yang sudah diverifikasi tidak disentuh, dan tidak ada baris yang dihapus.
 */
class SisihkanPromoJudiCommand extends Command
{
    protected $signature = 'ews:sisihkan-promo-judi
        {--hari=30 : Postingan yang diambil dalam sekian hari terakhir (1 sampai 90)}
        {--jalankan : Tandai tidak relevan; tanpa opsi ini hanya menghitung}';

    protected $description = 'Tandai tidak relevan alert menunggu yang seluruh postingannya promosi judi online.';

    private const RINGKASAN = '/promosi judi|promo judi|iklan judi|promosi slot|promosi situs judi|promosi togel/i';

    public function handle(IsuService $isu): int
    {
        $hari = max(1, min(90, (int) $this->option('hari')));
        $jalankan = (bool) $this->option('jalankan');
        $id = [];
        // Dipindai per potongan karena produksi menyimpan banyak baris; hanya kolom yang dibaca yang diambil.
        SumberKonten::query()->where('diambil_pada', '>=', now()->subDays($hari))
            ->select(['id', 'teks', 'ringkasan_ai'])->chunkById(1000, function ($bagian) use (&$id) {
                foreach ($bagian as $s) {
                    if (PromoJudi::cocok((string) $s->teks) || (preg_match(self::RINGKASAN, (string) $s->ringkasan_ai) && ! PromoJudi::penegakan((string) $s->ringkasan_ai))) {
                        $id[] = $s->id;
                    }
                }
            }, 'id');
        $jumlah = $isu->sisihkanOlehSistem($id, 'Promosi judi online, bukan suara warga.', $jalankan);

        $this->info(count($id)." postingan promosi judi dalam {$hari} hari terakhir; {$jumlah} alert menunggu tanpa tiket "
            .($jalankan ? 'ditandai tidak relevan.' : 'akan ditandai tidak relevan. Jalankan dengan --jalankan untuk menyimpan.'));

        return self::SUCCESS;
    }
}
