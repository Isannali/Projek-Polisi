<?php

namespace App\Support;

use App\Services\Ingesti\StatusPengambilan;
use Carbon\CarbonInterface;

/** Umur data terakhir: hijau di bawah 2x interval pengambilan (minimal 30 menit, jadwal workflow), kuning sampai 6x, lalu merah. */
final class Kesegaran
{
    public const INTERVAL_MENIT = 30;

    /** @return array{kelas: string, umur: string, menit: int} kelas: segar | agak-lama | basi */
    public static function dari(CarbonInterface $dataPer, ?int $intervalMenit = null): array
    {
        $menit = max(0, (int) $dataPer->diffInMinutes(now(), true));
        // Sama dengan StatusPengambilan::terlambat(): interval 24 jam tidak boleh tampak basi setelah 1 jam.
        $siklus = max(self::INTERVAL_MENIT, $intervalMenit ?? app(StatusPengambilan::class)->intervalMenit());

        return [
            'kelas' => $menit < 2 * $siklus ? 'segar' : ($menit < 6 * $siklus ? 'agak-lama' : 'basi'),
            'umur' => $menit < 1 ? 'baru saja' : ($menit < 60 ? $menit.' menit lalu' : ($menit < 2880 ? intdiv($menit, 60).' jam lalu' : intdiv($menit, 1440).' hari lalu')),
            'menit' => $menit,
        ];
    }
}
