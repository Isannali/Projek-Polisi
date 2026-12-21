<?php

namespace App\Console\Commands;

use App\Enums\PeranKode;
use App\Enums\StatusTiket;
use App\Models\Tiket;
use App\Services\Eskalasi\EskalasiService;
use Illuminate\Console\Command;

class EskalasiOtomatisCommand extends Command
{
    protected $signature = 'ews:eskalasi-otomatis';

    protected $description = 'Pengingat dan eskalasi otomatis: 15 menit belum diterima, terlambat penanganan (Polda), lewat 2x batas penanganan (Mabes).';

    public function handle(EskalasiService $eskalasi): int
    {
        $jumlah = 0;
        $sla = (int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('sla_jam');

        Tiket::query()
            ->where('status', StatusTiket::Terkirim->value)
            // Dihitung sejak dikirim/dialihkan, bukan sejak draft dibuat (sama dengan PoinRespons::ditugaskanPada).
            ->whereRaw("coalesce(dialihkan_pada, (select min(waktu) from tiket_status_log where tiket_id = tiket.id and ke = 'terkirim'), created_at) <= ?", [now()->subMinutes(15)])
            ->each(function (Tiket $tiket) use ($eskalasi, &$jumlah) {
                $jumlah += (int) $eskalasi->otomatis($tiket, 'pengingat_15m', [PeranKode::PiketSpkt],
                    'Tiket belum diterima', "Tiket {$tiket->nomor} belum diterima Polres lebih dari 15 menit.");
            });

        Tiket::query()
            ->whereNotIn('status', [...StatusTiket::nilaiSelesai(), StatusTiket::Baru->value])
            ->where('sla_batas_at', '<', now())
            ->each(function (Tiket $tiket) use ($eskalasi, &$jumlah) {
                $jumlah += (int) $eskalasi->otomatis($tiket, 'polda', [PeranKode::CommandCenter],
                    'Tiket terlambat penanganan', "Tiket {$tiket->nomor} lewat batas waktu. Masuk daftar eskalasi Polda.");
            });

        Tiket::query()
            ->whereNotIn('status', [...StatusTiket::nilaiSelesai(), StatusTiket::Baru->value])
            ->where('sla_batas_at', '<', now()->subHours($sla))
            ->each(function (Tiket $tiket) use ($eskalasi, &$jumlah) {
                $jumlah += (int) $eskalasi->otomatis($tiket, 'mabes', [PeranKode::CommandCenter, PeranKode::Pimpinan],
                    'Tiket lewat 2x batas penanganan', "Tiket {$tiket->nomor} lewat 2x batas waktu. Eskalasi ke Mabes dan pimpinan.");
            });

        $this->info("Eskalasi otomatis dikirim: {$jumlah}.");

        return self::SUCCESS;
    }
}
