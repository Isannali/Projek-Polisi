<?php

namespace App\Console\Commands;

use App\Models\PengambilanLog;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * Menunggu sampai tidak ada pengambilan yang berjalan. Dipakai infra/deploy.sh sebelum mengganti kontainer:
 * siklus yang ikut mati saat kontainernya diganti tidak diulang di jam itu.
 */
class TungguPengambilanCommand extends Command
{
    /** Siklus dengan pemicu ini berjalan di layanan scheduler; pemicu lain berjalan di kontainer app. */
    private const PEMICU_SCHEDULER = ['terjadwal', 'historis'];

    protected $signature = 'ews:tunggu-pengambilan
        {--scheduler : Tunggu juga yang berjalan di layanan scheduler: putaran per jam, historis, pantau viral dan live}
        {--maks=45 : Batas tunggu dalam menit}';

    protected $description = 'Tunggu sampai pengambilan yang berjalan selesai (dipakai saat deploy).';

    public function handle(Schedule $jadwal): int
    {
        $maks = max(1, (int) $this->option('maks'));
        $batas = now()->addMinutes($maks);
        $diumumkan = false;

        // shortcut: log tidak punya denyut, jadi siklus yang mati tanpa sempat ditutup ikut ditunggu sampai --maks menit;
        // tambah kolom denyut bila itu sering terjadi.
        while (now()->lt($batas) && ($apa = $this->berjalan($jadwal, $maks))) {
            if (! $diumumkan) {
                $this->info("Menunggu {$apa} selesai (paling lama {$maks} menit).");
                $diumumkan = true;
            }
            Sleep::for(5)->seconds();
        }

        if ($diumumkan && $this->berjalan($jadwal, $maks)) {
            $this->warn('Batas tunggu habis; yang masih berjalan akan terputus bila kontainernya diganti.');
        }

        return self::SUCCESS;
    }

    private function berjalan(Schedule $jadwal, int $maks): ?string
    {
        $log = PengambilanLog::query()
            ->where('status', 'berjalan')
            ->when(! $this->option('scheduler'), fn ($kueri) => $kueri->whereNotIn('pemicu', self::PEMICU_SCHEDULER))
            ->where('mulai', '>', now()->subMinutes($maks))
            ->latest('id')
            ->first();
        if ($log) {
            return "putaran {$log->pemicu} yang mulai {$log->mulai->timezone('Asia/Jakarta')->format('H.i')} WIB";
        }

        if ($this->option('scheduler')) {
            // Pantau viral dan live tidak tercatat di log; kunci tanpa-tumpang-tindih penjadwal ada selama perintahnya berjalan.
            foreach ($jadwal->events() as $acara) {
                if (str_contains((string) $acara->command, 'ews:pantau') && $acara->mutex->exists($acara)) {
                    return 'ews:pantau'.Str::after((string) $acara->command, 'ews:pantau');
                }
            }
        }

        return null;
    }
}
