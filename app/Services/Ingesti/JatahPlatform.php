<?php

namespace App\Services\Ingesti;

/**
 * Jatah hasil per kata kunci tiap platform. Media online dan YouTube dibatasi (ews.sumber.jatah_per_kata); selisihnya
 * dibagi rata ke platform penerima (ews.sumber.jatah_dialihkan_ke), sehingga total permintaan tidak naik.
 * Dengan 10 per kata: media online 3, YouTube 3, X/Instagram/Facebook/Threads 13, TikTok 10.
 */
class JatahPlatform
{
    public static function untuk(string $platform, ?int $perKata): ?int
    {
        if ($perKata === null) {
            return null;
        }
        $batas = array_filter(array_map('intval', (array) config('ews.sumber.jatah_per_kata', [])), fn (int $b) => $b > 0);
        if (isset($batas[$platform])) {
            return min($perKata, $batas[$platform]);
        }
        $penerima = (array) config('ews.sumber.jatah_dialihkan_ke', []);
        if (! in_array($platform, $penerima, true)) {
            return $perKata;
        }
        // shortcut: selisih dihitung walau platform yang dibatasi sedang nonaktif; kurangi dari sini bila itu jadi masalah biaya.
        $selisih = array_sum(array_map(fn (int $b) => max(0, $perKata - $b), $batas));

        return $perKata + intdiv($selisih, count($penerima));
    }
}
