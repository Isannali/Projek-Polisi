<?php

namespace App\Console\Commands;

use App\Models\ArsipKonten;
use App\Models\Mention;
use App\Models\SumberKonten;
use App\Services\Audit\AuditLogger;
use App\Services\Konfigurasi\ParameterService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Retensi konten media sosial. Tiket tidak pernah dihapus (catatan audit).
 * Hanya berjalan bila parameter retensi_aktif = ya, kecuali dengan --dry-run.
 * Hanya bulan (WIB) yang arsipnya sudah diunduh dan jumlah postingannya masih sama yang dihapus; sisanya dilewati.
 */
class RetensiKontenCommand extends Command
{
    protected $signature = 'ews:retensi {--dry-run : Hanya hitung, tanpa menghapus}';

    protected $description = 'Hapus konten media sosial yang lebih tua dari masa retensi dan arsipnya sudah diunduh.';

    public function handle(ParameterService $parameter, AuditLogger $audit): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! $parameter->nilai('retensi_aktif')) {
            $this->info('Retensi nonaktif. Aktifkan lewat Admin > Parameter.');

            return self::SUCCESS;
        }

        $batas = now()->subDays((int) $parameter->nilai('retensi_konten_hari'));
        // Bulan yang sudah pernah dihapus lalu terisi data susulan belum punya arsip untuk data itu.
        $diarsipkan = ArsipKonten::query()->whereNotNull('diunduh_pada')->whereNull('dihapus_pada')->pluck('jumlah_postingan', 'periode');
        $total = 0;
        $dilewati = 0;

        // Satu bulan WIB per putaran, dari yang tertua; yang sebagian saja lewat batas tidak ikut.
        $tertua = SumberKonten::query()->min('diambil_pada');
        $bulan = $tertua ? CarbonImmutable::parse($tertua, 'UTC')->setTimezone('Asia/Jakarta')->startOfMonth() : null;
        while ($bulan && $bulan < $batas) {
            $awal = $bulan->setTimezone('UTC');
            $akhir = $bulan->addMonth()->setTimezone('UTC');
            $konten = fn () => SumberKonten::query()->where('diambil_pada', '>=', $awal)->where('diambil_pada', '<', min($akhir, $batas));
            $jumlah = $konten()->count();
            if ($jumlah > 0 && (int) ($diarsipkan[$bulan->format('Y-m')] ?? -1) !== $jumlah) {
                $dilewati += $jumlah;
            } elseif ($jumlah > 0 && ! $dryRun) {
                DB::transaction(function () use ($konten, $bulan, $jumlah, $audit) {
                    Mention::query()->whereIn('sumber_konten_id', $konten()->select('id'))->delete();
                    $konten()->delete();
                    // Tanpa penanda ini halaman Arsip masih menawarkan "Hapus dari SAS" untuk bulan yang sudah kosong.
                    $arsip = ArsipKonten::where('periode', $bulan->format('Y-m'))->first();
                    $arsip->update(['dihapus_pada' => now()]);
                    $audit->catat(null, 'retensi.hapus', 'arsip_konten', $arsip->id, null, ['periode' => $arsip->periode, 'postingan' => $jumlah]);
                });
                $total += $jumlah;
            } else {
                $total += $jumlah;
            }
            $bulan = $bulan->addMonth();
        }

        $this->info(($dryRun ? "Dry-run: {$total} konten siap dihapus" : "Dihapus {$total} konten")." lebih tua dari {$batas->toDateString()}.");
        $this->info("Dilewati {$dilewati} konten karena arsip bulannya belum diunduh atau datanya berubah sejak diunduh.");

        return self::SUCCESS;
    }
}
