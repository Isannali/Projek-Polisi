<?php

namespace App\Console\Commands;

use App\Models\PengambilanLog;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;

/**
 * Siklus yang dibatalkan di tengah jalan (workflow dihentikan) tidak sempat melepas kunci siklus, sehingga semua
 * pengambilan berikutnya dilewati sampai kunci kedaluwarsa (125 menit). Perintah ini melepasnya dan menandai log
 * yang masih "berjalan" sebagai terputus. Dipanggil workflow saat dibatalkan, saat layanan scheduler mulai
 * (infra/docker-compose.yml), atau manual saat darurat.
 */
class LepasKunciPengambilanCommand extends Command
{
    protected $signature = 'ews:lepas-kunci';

    protected $description = 'Lepas kunci putaran pengambilan yang tertinggal dan tandai log berjalan sebagai terputus.';

    public function handle(Schedule $jadwal): int
    {
        Cache::lock('ews.ingest.siklus')->forceRelease();
        // Kunci "tanpa tumpang-tindih" penjadwal ikut tertinggal bila siklus dimatikan paksa (image tanpa pcntl, Laravel
        // tidak sempat melepasnya): siklus per jam dilewati sampai 180 menit walau kunci di atas sudah lepas.
        foreach ($jadwal->events() as $acara) {
            if (str_contains((string) $acara->command, 'ews:ingest')) {
                $acara->mutex->forget($acara);
            }
        }
        app(\App\Services\Ingesti\AmbilCepat::class)->putus();
        $terputus = PengambilanLog::query()->where('status', 'berjalan')->update(['status' => 'terputus', 'selesai' => now()]);

        $this->info("Kunci putaran pengambilan dilepas; {$terputus} log berjalan ditandai terputus.");

        return self::SUCCESS;
    }
}
