<?php

namespace App\Console\Commands;

use App\Models\Isu;
use App\Services\Isu\KejadianService;
use Illuminate\Console\Command;

/** Sekali jalan untuk data lama: wilayah alert dalam satu topik diselaraskan ke satuan paling spesifik. Bawaannya hanya menghitung. */
class SelaraskanWilayahTopikCommand extends Command
{
    protected $signature = 'ews:selaraskan-wilayah-topik {--jalankan : Tulis perubahan (tanpa ini hanya menghitung)}';

    protected $description = 'Selaraskan wilayah alert dalam satu topik ke satuan paling spesifik bila wilayahnya satu garis.';

    public function handle(KejadianService $kejadian): int
    {
        $simpan = (bool) $this->option('jalankan');
        $topik = 0;
        $alert = 0;
        $ids = Isu::query()->whereNotNull('kejadian_id')->groupBy('kejadian_id')->havingRaw('count(*) > 1')->pluck('kejadian_id');
        foreach ($ids as $id) {
            $n = count($kejadian->selaraskanWilayah((int) $id, $simpan));
            $topik += $n > 0 ? 1 : 0;
            $alert += $n;
        }
        $this->info("{$alert} alert di {$topik} topik ".($simpan ? 'diselaraskan.' : 'akan diselaraskan. Uji coba: tambahkan --jalankan untuk menyimpan.'));

        return self::SUCCESS;
    }
}
