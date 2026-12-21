<?php

namespace App\Console\Commands;

use App\Models\SumberKonten;
use App\Services\Ingesti\ApifySumberKonten;
use App\Services\Isu\IsuService;
use Illuminate\Console\Command;

/**
 * Menyisihkan alert lama yang seluruh postingannya diunggah akun instansi kepolisian (Polda, Polres, Polsek, Humas),
 * supaya antrean berisi suara warga. Pasangan saringan pengambilan ews.sumber.lewati_akun_instansi untuk data yang
 * sudah terlanjur masuk. Alert bertiket atau yang sudah diverifikasi tidak disentuh, dan tidak ada baris yang dihapus.
 */
class SisihkanInstansiCommand extends Command
{
    protected $signature = 'ews:sisihkan-instansi
        {--hari=7 : Postingan yang diambil dalam sekian hari terakhir (1 sampai 90)}
        {--jalankan : Tandai tidak relevan; tanpa opsi ini hanya menghitung}';

    protected $description = 'Tandai tidak relevan alert menunggu yang seluruh postingannya dari akun instansi kepolisian.';

    /** Bagian alamat Facebook yang bukan nama halaman. */
    private const BUKAN_HALAMAN = ['permalink.php', 'story.php', 'profile.php', 'video.php', 'photo.php', 'groups', 'watch', 'share', 'reel', 'photo', 'photos', 'people', 'events', 'posts'];

    public function handle(ApifySumberKonten $apify, IsuService $isu): int
    {
        $hari = max(1, min(90, (int) $this->option('hari')));
        $jalankan = (bool) $this->option('jalankan');
        // Facebook tidak menyimpan nama akun; nama halaman dibaca dari alamat postingannya bila ada.
        $id = SumberKonten::query()->where('diambil_pada', '>=', now()->subDays($hari))->get(['id', 'platform', 'akun', 'tautan'])
            ->filter(fn (SumberKonten $s) => $apify->penulisInstansi($s->akun ?? ($s->platform === 'facebook' ? $this->halamanFacebook((string) $s->tautan) : null)))
            ->pluck('id')->all();
        $jumlah = $isu->sisihkanOlehSistem($id, 'Unggahan akun instansi kepolisian, bukan suara warga.', $jalankan);

        $this->info(count($id)." postingan dari akun instansi dalam {$hari} hari terakhir; {$jumlah} alert menunggu tanpa tiket "
            .($jalankan ? 'ditandai tidak relevan.' : 'akan ditandai tidak relevan. Jalankan dengan --jalankan untuk menyimpan.'));

        return self::SUCCESS;
    }

    private function halamanFacebook(string $tautan): ?string
    {
        $bagian = explode('/', trim((string) parse_url($tautan, PHP_URL_PATH), '/'))[0] ?? '';

        return $bagian === '' || in_array(strtolower($bagian), self::BUKAN_HALAMAN, true) ? null : $bagian;
    }
}
