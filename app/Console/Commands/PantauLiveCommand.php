<?php

namespace App\Console\Commands;

use App\Services\Ingesti\ApifyBudget;
use App\Services\Ingesti\KendaliPengambilan;
use App\Services\Ingesti\PantauLive;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class PantauLiveCommand extends Command
{
    protected $signature = 'ews:pantau-live';

    protected $description = 'Cek siaran live akun yang dipantau dan beri tahu bila ada yang live atau komentarnya negatif.';

    public function handle(PantauLive $pantau, KendaliPengambilan $kendali): int
    {
        if (config('ews.sumber.driver') !== 'apify' || $kendali->dijedaSampai()) {
            $this->info('Pantau live dilewati: pengambilan data tidak aktif atau sedang dijeda.');

            return self::SUCCESS;
        }
        if (PantauLive::daftarAkun() === []) {
            $this->info('Pantau live dilewati: belum ada akun yang dipantau.');

            return self::SUCCESS;
        }

        // Jatah live terbuka per jam, jadi habis sebelum jam berganti adalah keadaan biasa: dilewati tanpa galat, bukan ditolak run demi run.
        if (ApifyBudget::sisaLiveUsd() < 0.01) {
            $this->info((float) config('ews.anggaran.live') > 0
                ? 'Pantau live dilewati: jatah kredit pantau live sampai jam ini sudah habis.'
                : 'Pantau live dilewati: belum diberi jatah kredit (ews.anggaran.live = 0).');

            return self::SUCCESS;
        }

        $lock = Cache::lock('ews.live', 600);
        if (! $lock->get()) {
            $this->info('Pantau live lain sedang berjalan.');

            return self::SUCCESS;
        }

        try {
            $hasil = ApifyBudget::sebagai('live', fn () => $pantau->jalankan(now()));
        } finally {
            $lock->release();
        }

        $this->info("Pantau live: {$hasil['akun']} akun dicek, {$hasil['live']} sedang live, {$hasil['baru']} baru, {$hasil['gagal']} gagal."
            .($hasil['galat'] ? ' '.$hasil['galat'] : ''));

        return $hasil['gagal'] > 0 && $hasil['gagal'] >= $hasil['akun'] ? self::FAILURE : self::SUCCESS;
    }
}
