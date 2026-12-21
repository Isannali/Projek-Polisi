<?php

namespace App\Console\Commands;

use App\Enums\PeranKode;
use App\Enums\StatusTiket;
use App\Models\Isu;
use App\Models\Tiket;
use App\Services\Isu\IsuService;
use App\Services\Notifikasi\NotifikasiService;
use Illuminate\Console\Command;

class SlaPengingatCommand extends Command
{
    protected $signature = 'ews:sla-pengingat';

    protected $description = 'Beri tahu piket SPKT bila tiket mendekati batas waktu respons, dan Command Center bila peringatan dini melewati batas tanpa tiket.';

    public function handle(NotifikasiService $notifikasi, IsuService $isuService): int
    {
        $batas = now()->addMinutes((int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('sla_peringatan_menit'));
        $jumlah = 0;

        Tiket::query()
            ->whereNotIn('status', [...StatusTiket::nilaiSelesai(), StatusTiket::Baru->value])
            ->whereNull('sla_peringatan_pada')
            ->where('sla_batas_at', '<=', $batas)
            ->each(function (Tiket $tiket) use ($notifikasi, &$jumlah) {
                $penerima = $notifikasi->penerimaTiket($tiket, [PeranKode::Supervisor, PeranKode::PiketSpkt]);

                if ($tiket->pic_pengguna_id) {
                    $penerima = $penerima->push($tiket->pic)->filter()->unique('id');
                }

                $notifikasi->kirim($penerima, 'Batas waktu mendekati', "Tiket {$tiket->nomor} mendekati batas waktu respons.", $tiket);
                $tiket->update(['sla_peringatan_pada' => now()]);
                $jumlah++;
            });

        // Hanya mengingatkan: status alert dan pembuatan tiket tetap keputusan Command Center.
        // Penanda yang lebih tua dari diverifikasi_pada berarti alert dikirim ulang, jadi diingatkan lagi.
        $alert = 0;
        Isu::query()->terlambatTiket()
            ->where(fn ($q) => $q->whereNull('tiket_peringatan_pada')->orWhereColumn('tiket_peringatan_pada', '<', 'diverifikasi_pada'))
            ->eachById(function (Isu $isu) use ($isuService, &$alert) {
                $isuService->beritahuCommandCenter($isu, 'Peringatan dini belum punya tiket',
                    "Data \"{$isu->ringkasan}\" level {$isu->level->label()} melewati batas waktu dan belum dibuatkan tiket.", pembuatTiket: true);
                $isu->update(['tiket_peringatan_pada' => now()]);
                $alert++;
            });

        $this->info("Pengingat batas penanganan dikirim untuk {$jumlah} tiket dan {$alert} peringatan dini belum bertiket.");

        return self::SUCCESS;
    }
}
