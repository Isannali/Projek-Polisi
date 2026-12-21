<?php

namespace App\Jobs;

use App\Models\Isu;
use App\Services\Ews\BahanBobot;
use App\Services\Ews\LevelOtomatis;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Siapkan bahan pratinjau bobot untuk semua alert, satu potongan (BahanBobot::PER_POTONGAN alert) per job, lalu
 * antrekan potongan berikutnya. Pembangunan yang sudah diganti pembangunan lebih baru berhenti sendiri.
 */
class SiapkanBahanBobot implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Di bawah retry_after koneksi database (90 detik). */
    public int $timeout = 80;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly string $token,
        public readonly string $versi,
        public readonly int $setelahId = 0,
        public readonly int $nomor = 0,
        public readonly int $diproses = 0,
    ) {}

    public function handle(BahanBobot $bahanBobot, LevelOtomatis $level): void
    {
        if ($bahanBobot->usang($this->token)) {
            // Potongan yang sudah tersimpan tidak akan dipakai: buang supaya tabel cache tidak menumpuk.
            $bahanBobot->buangPotongan($this->token, $this->nomor);

            return;
        }

        $batas = (int) config('ews.bahan_bobot_per_potongan', BahanBobot::PER_POTONGAN);
        $baris = [];
        Isu::query()->has('mention')->where('id', '>', $this->setelahId)->with('sumber')
            ->chunkById(min(200, $batas), function ($daftar) use (&$baris, $batas, $level) {
                foreach ($daftar as $isu) {
                    $baris[] = [$isu->id, $isu->level->value, (float) $isu->skor, $level->bahan($isu->sumber)];
                    if (count($baris) >= $batas) {
                        return false;
                    }
                }
            });

        $diproses = $this->diproses + count($baris);
        if ($baris !== []) {
            $bahanBobot->simpanPotongan($this->token, $this->nomor, $baris, $diproses);
        }
        if (count($baris) < $batas) {
            $bahanBobot->selesai($this->token, $this->versi, $this->nomor + ($baris === [] ? 0 : 1), $diproses);

            return;
        }

        self::dispatch($this->token, $this->versi, end($baris)[0], $this->nomor + 1, $diproses);
    }

    public function failed(?\Throwable $e): void
    {
        app(BahanBobot::class)->gagal($this->token);
    }
}
