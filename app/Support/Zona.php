<?php

namespace App\Support;

/**
 * Zona waktu tampilan per pengguna (WIB, WITA, WIT). Hanya memengaruhi jam yang ditampilkan di halaman.
 * Batas hari KPI, rekap, dan jadwal pengambilan tetap WIB.
 */
class Zona
{
    public const PILIHAN = ['Asia/Jakarta' => 'WIB', 'Asia/Makassar' => 'WITA', 'Asia/Jayapura' => 'WIT'];

    public static function nama(): string
    {
        $zona = auth()->user()?->zona_waktu;

        return is_string($zona) && isset(self::PILIHAN[$zona]) ? $zona : 'Asia/Jakarta';
    }

    public static function label(): string
    {
        return self::PILIHAN[self::nama()];
    }

    /** Ekspresi SQL tanggal WIB (Y-m-d) dari kolom waktu UTC, untuk GROUP BY di sqlite dan Postgres. WIB selalu +7 jam. */
    public static function tanggalWibSql(string $kolom): string
    {
        return \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql'
            ? "to_char({$kolom} + interval '7 hours', 'YYYY-MM-DD')"
            : "date({$kolom}, '+7 hours')";
    }

    /** Waktu dalam zona pengguna dengan label zonanya (mis. "30 Nov 2026, 14.05 WIB"). */
    public static function waktu(?\Carbon\CarbonInterface $waktu, string $format = 'd M Y, H.i'): string
    {
        if ($waktu === null) {
            return '—';
        }

        return $waktu->copy()->setTimezone(self::nama())->locale('id')->translatedFormat($format).' '.self::label();
    }

    /** Durasi dalam menit: "2 j 15 m"; terlewat: "lewat 2 j 15 m". */
    public static function durasi(?int $menit, bool $lewat = false): string
    {
        if ($menit === null) {
            return '—';
        }
        $menit = abs($menit);
        // Lewat sehari: hari + jam, menit tidak lagi berarti di skala itu.
        $teks = match (true) {
            $menit >= 1440 => intdiv($menit, 1440).' hari '.intdiv($menit % 1440, 60).' j',
            $menit >= 60 => intdiv($menit, 60).' j '.($menit % 60).' m',
            default => $menit.' m',
        };

        return $lewat ? 'lewat '.$teks : $teks;
    }
}
