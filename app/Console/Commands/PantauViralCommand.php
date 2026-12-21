<?php

namespace App\Console\Commands;

use App\Services\Ingesti\KendaliPengambilan;
use App\Services\Ingesti\PantauViral;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class PantauViralCommand extends Command
{
    protected $signature = 'ews:pantau-viral';

    protected $description = 'Buka ulang postingan muda lewat tautan, simpan riwayat angkanya, dan beri tahu bila naik cepat.';

    public function handle(PantauViral $pantau, KendaliPengambilan $kendali): int
    {
        if (config('ews.sumber.driver') !== 'apify' || $kendali->dijedaSampai()) {
            $this->info('Pantau viral dilewati: pengambilan data tidak aktif atau sedang dijeda.');

            return self::SUCCESS;
        }

        $lock = Cache::lock('ews.pantau', 1800);
        if (! $lock->get()) {
            $this->info('Pantau viral lain sedang berjalan.');

            return self::SUCCESS;
        }

        try {
            $hasil = \App\Services\Ingesti\ApifyBudget::sebagai('pantau', fn () => $pantau->jalankan(now()));
        } finally {
            $lock->release();
        }

        $this->info("Pantau viral: {$hasil['dicek']} diperbarui, {$hasil['tidak_ditemukan']} tidak ditemukan, {$hasil['lonjakan']} naik cepat, {$hasil['gagal']} gagal, komentar {$hasil['komentar']} postingan."
            .($hasil['galat'] ? ' '.$hasil['galat'] : ''));

        return $hasil['gagal'] > 0 && $hasil['dicek'] === 0 ? self::FAILURE : self::SUCCESS;
    }
}
