<?php

namespace App\Support;

/**
 * Perkiraan besok (satu hari penuh) dari deret harian WIB yang hari terakhirnya hari ini. Hari ini belum penuh, jadi digenapkan dulu:
 * hitungan sejauh ini + sisa hari dengan laju kemarin. Lalu ditambah setengah selisihnya dengan dua hari lalu.
 * Tanpa penggenapan, hari ini yang baru separuh selalu kalah dari dua hari lalu dan semua perkiraan tampak turun.
 */
final class PerkiraanBesok
{
    /** @param list<int> $v */
    public static function dari(array $v): int
    {
        $n = count($v);
        if ($n < 3) {
            return (int) end($v);
        }
        $sisa = 1 - now('Asia/Jakarta')->secondsSinceMidnight() / 86400;
        $hariIni = $v[$n - 1] + $sisa * $v[$n - 2];

        return max(0, (int) round($hariIni + ($hariIni - $v[$n - 3]) / 2));
    }
}
