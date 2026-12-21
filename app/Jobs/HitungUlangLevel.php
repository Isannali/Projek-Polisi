<?php

namespace App\Jobs;

use App\Services\Ews\LevelOtomatis;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Hitung ulang level semua alert di worker antrean setelah bobot, ambang, atau parameter level diubah.
 *
 * Satu job hanya mengerjakan PER_JOB alert (beberapa detik), lalu mengantrekan lanjutannya mulai dari id berikutnya.
 * Jadi pada 60 ribu alert tidak ada satu proses yang berjalan bermenit-menit: batas waktu job dan retry_after antrean
 * (90 detik) tidak terlampaui, dan bila worker mati di tengah (misalnya saat deploy) hanya potongan itu yang diulang.
 *
 * Setiap simpan membuat putaran baru. Putaran lama berhenti sendiri di potongan berikutnya, supaya dua simpan berturut-turut
 * tidak menghitung ulang bersamaan; putaran terbaru selalu mulai dari awal dengan nilai yang berlaku.
 */
class HitungUlangLevel implements ShouldQueue
{
    use Queueable;

    /** Alert per job (bisa diubah lewat config ews.hitung_ulang_per_job). Sekitar 4 ms per alert, jadi satu job selesai jauh di bawah $timeout. */
    public const PER_JOB = 1000;

    private const KUNCI_PUTARAN = 'ews:hitung-ulang-level:putaran';

    private const KUNCI_STATUS = 'ews:hitung-ulang-level:status';

    public int $tries = 5;

    /** Harus di bawah retry_after koneksi database (90 detik) supaya job tidak diambil dua kali. */
    public int $timeout = 80;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly string $putaran,
        public readonly int $setelahId = 0,
        public readonly int $diproses = 0,
        public readonly int $berubah = 0,
    ) {}

    /** Mulai putaran baru dari alert pertama; putaran yang masih berjalan akan berhenti sendiri. */
    public static function mulai(): string
    {
        $putaran = (string) Str::ulid();
        Cache::forever(self::KUNCI_PUTARAN, $putaran);
        Cache::forever(self::KUNCI_STATUS, ['putaran' => $putaran, 'keadaan' => 'menunggu', 'mulai' => now()->toIso8601String(),
            'diperbarui' => now()->toIso8601String(), 'diproses' => 0, 'berubah' => 0]);
        self::dispatch($putaran);

        return $putaran;
    }

    /**
     * Keadaan putaran terakhir untuk halaman Parameter, atau null bila belum pernah ada.
     *
     * @return array{putaran: string, keadaan: string, mulai: string, diperbarui: string, diproses: int, berubah: int}|null
     */
    public static function status(): ?array
    {
        return Cache::get(self::KUNCI_STATUS);
    }

    /** Putaran ini sudah diganti putaran yang lebih baru. Kunci yang hilang (cache dibersihkan) tidak menghentikan putaran. */
    private function usang(): bool
    {
        $aktif = Cache::get(self::KUNCI_PUTARAN);

        return $aktif !== null && $aktif !== $this->putaran;
    }

    public function handle(LevelOtomatis $level): void
    {
        if ($this->usang()) {
            return;
        }

        $hasil = $level->terapkanKeRentang($this->setelahId, (int) config('ews.hitung_ulang_per_job', self::PER_JOB));
        $diproses = $this->diproses + $hasil['diproses'];
        $berubah = $this->berubah + $hasil['berubah'];
        $selesai = $hasil['terakhir'] === null;
        // Semua skor sudah mengikuti nilai baru: level data negatif ditetapkan dari peringkatnya, sekali di akhir putaran.
        if ($selesai && ! $this->usang()) {
            $berubah += $level->terapkanPeringkat(sebab: 'Parameter diubah: ')['berubah'];
        }

        // Putaran baru bisa mulai selagi potongan ini berjalan: jangan timpa statusnya.
        if (! $this->usang()) {
            $this->simpanStatus($selesai ? 'selesai' : 'berjalan', $diproses, $berubah);
        }

        if (! $selesai) {
            self::dispatch($this->putaran, $hasil['terakhir'], $diproses, $berubah);
        }
    }

    public function failed(?\Throwable $e): void
    {
        if (! $this->usang()) {
            $this->simpanStatus('gagal', $this->diproses, $this->berubah);
        }
    }

    private function simpanStatus(string $keadaan, int $diproses, int $berubah): void
    {
        $lama = self::status() ?? [];
        Cache::forever(self::KUNCI_STATUS, ['putaran' => $this->putaran, 'keadaan' => $keadaan, 'mulai' => $lama['mulai'] ?? now()->toIso8601String(),
            'diperbarui' => now()->toIso8601String(), 'diproses' => $diproses, 'berubah' => $berubah]);
    }
}
