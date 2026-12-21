<?php

namespace App\Services\Ingesti;

use App\Console\Commands\IngestKontenCommand;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Pengambilan per jam tanpa cron luar (2 Desember 2026). Jadwal GitHub Actions hanya jalan sekitar dua kali sehari,
 * jadi polling notifikasi dari halaman SAS yang terbuka memicu workflow sekali per jam WIB, mulai menit ke-15.
 * Slot per jam tetap dijaga IngestKontenCommand; workflow yang sedang berjalan membuat pemicu berikutnya mengantre.
 * shortcut: hanya jalan selama ada petugas yang membuka SAS; pasang cron luar (infra/VPS.md) bila perlu 24 jam penuh.
 */
class PemicuPerJam
{
    public const MENIT_MULAI = 15;

    public function __construct(private readonly PemicuWorkflow $pemicu) {}

    /** Permintaan Ambil data sekarang yang belum dimulai dipicu ulang paling cepat tiap sekian menit. */
    public const ULANG_MANUAL_MENIT = 10;

    /** @return bool true bila workflow dipicu pada panggilan ini */
    public function cek(): bool
    {
        if (! $this->pemicu->aktif()) {
            return false;
        }

        try {
            $sekarang = now('Asia/Jakarta');
            // Cache::add atomik: dari banyak polling bersamaan, hanya satu yang memicu tiap jam.
            $jam = $sekarang->minute >= self::MENIT_MULAI && Cache::add('ews.pemicu-jam.'.$sekarang->format('Y-m-d-H'), true, now()->addHours(2));
            // Run yang dipicu tombol bisa dibatalkan GitHub (antrean bersama migrasi); permintaannya lalu tertahan.
            // Penanda dihapus saat run mulai memprosesnya, jadi yang masih ada berarti belum dimulai.
            $manual = ! $jam && Cache::has(IngestKontenCommand::KUNCI_MANUAL) && ! app(PenarikanSegera::class)->langsung()
                && Cache::add('ews.pemicu-manual', true, now()->addMinutes(self::ULANG_MANUAL_MENIT));

            return ($jam || $manual) && $this->pemicu->picu();
        } catch (Throwable) {
            return false;
        }
    }
}
