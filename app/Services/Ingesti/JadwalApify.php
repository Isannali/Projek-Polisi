<?php

namespace App\Services\Ingesti;

use App\Models\Pengaturan;
use App\Models\Pengguna;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

class JadwalApify
{
    private const KUNCI = 'apify.jadwal';
    private const DEFAULT = 1;

    public function __construct(private readonly AuditLogger $audit) {}

    public function minimum(): int
    {
        // Tidak dikunci ke paket pengambilan data; batas biaya tetap dijaga ApifyBudget.
        return 1;
    }

    /** Interval dalam jam, dibulatkan ke atas (tampilan admin berbasis jam); jadwal sebenarnya memakai intervalMenit(). */
    public function interval(): int
    {
        return max($this->minimum(), (int) ceil($this->intervalMenit() / 60));
    }

    /** Menit: interval_menit, atau interval_jam lama x 60, atau bawaan 60. Pengambilan otomatis paling sering tiap 60 menit. */
    public function intervalMenit(): int
    {
        $nilai = Pengaturan::find(self::KUNCI)?->nilai ?? [];
        $menit = isset($nilai['interval_menit']) ? (int) $nilai['interval_menit'] : (int) ($nilai['interval_jam'] ?? self::DEFAULT) * 60;

        return max(60, min(1440, $menit));
    }

    public function simpan(int $jam, int $adminId): void
    {
        if ($jam < $this->minimum() || $jam > 24) {
            throw new DomainException('Jadwal pengambilan harus antara '.$this->minimum().' dan 24 jam.');
        }

        DB::transaction(function () use ($jam, $adminId): void {
            $sebelum = Pengaturan::find(self::KUNCI)?->nilai ?? null;
            $menit = $jam * 60;
            Pengaturan::updateOrCreate(['kunci' => self::KUNCI], ['nilai' => ['interval_menit' => $menit], 'diubah_oleh' => $adminId]);
            $this->audit->catat(Pengguna::findOrFail($adminId), 'apify.jadwal.ubah', 'pengaturan', null,
                $sebelum === null ? null : ['interval_menit' => (int) ($sebelum['interval_menit'] ?? ($sebelum['interval_jam'] ?? self::DEFAULT) * 60)], ['interval_menit' => $menit]);
        });
    }

    /** Slot jatuh tiap intervalMenit() sejak 06.15 WIB. */
    private function slot(CarbonImmutable $sekarang, int $maju = 0): CarbonImmutable
    {
        $awal = CarbonImmutable::create(2000, 1, 1, 6, 15, 0, 'Asia/Jakarta');
        $intervalDetik = $this->intervalMenit() * 60;

        return $awal->addSeconds((intdiv($sekarang->timestamp - $awal->timestamp, $intervalDetik) + $maju) * $intervalDetik);
    }

    /** Return the eligible scheduled slot key, allowing up to 1 hour of workflow delay. */
    public function slotSaatIni(): ?string
    {
        $sekarang = CarbonImmutable::now('Asia/Jakarta');
        $slot = $this->slot($sekarang);

        return $sekarang->timestamp < $slot->timestamp + 3600
            ? $slot->format('Y-m-d-H-i')
            : null;
    }

    public function slotBerikutnya(): CarbonImmutable
    {
        return $this->slot(CarbonImmutable::now('Asia/Jakarta'), 1);
    }
}
