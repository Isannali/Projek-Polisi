<?php

namespace App\Support;

/**
 * Satu-satunya daftar rentang waktu untuk dasbor, Antrean alert, Data teratas, Sebaran wilayah, dan Platform,
 * supaya angka antarhalaman bisa dibandingkan dan label sama di semua tempat. Nilai lama (24h, 7d, 30d, 90d
 * dan hari angka di Peta) tetap diterima agar tautan dan penanda lama berfungsi.
 */
final class Rentang
{
    public const SEMUA = 'semua';

    /**
     * kode => label. "30 hari" diganti Bulan ini dan Bulan lalu (QC 15 Des 2026): sesuai laporan bulanan, dan tanggal awalnya
     * tidak bergeser tiap hari. "Minggu ini" tidak ada karena sudah diwakili 7 hari terakhir.
     */
    private const OPSI = [
        // Kode '24j' tetap (tautan lama); isinya hari ini WIB, sama dengan "Hari ini" di Ringkasan (keputusan 10 Des 2026).
        '24j' => 'Hari ini',
        '7h' => '7 hari',
        'bulan' => 'Bulan ini',
        'bulan_lalu' => 'Bulan lalu',
        self::SEMUA => 'Semua waktu',
    ];

    /** Kode lama dari tautan tersimpan: 30 hari dibaca Bulan ini, 90 hari Semua waktu. */
    private const LAMA = ['24h' => '24j', '7d' => '7h', '30d' => 'bulan', '30h' => 'bulan', '90d' => self::SEMUA, '90h' => self::SEMUA,
        '1' => '24j', '7' => '7h', '30' => 'bulan', '90' => self::SEMUA];

    /** Kode baku dari nilai query (baru atau lama); null bila tidak dikenal. */
    public static function kode(mixed $nilai): ?string
    {
        if (! is_string($nilai) && ! is_int($nilai)) {
            return null;
        }
        $nilai = (string) $nilai;

        return isset(self::OPSI[$nilai]) ? $nilai : (self::LAMA[$nilai] ?? null);
    }

    /** @return array<string, string> kode => label */
    public static function opsi(): array
    {
        return self::OPSI;
    }

    public static function label(?string $kode): string
    {
        return self::OPSI[$kode ?? self::SEMUA] ?? self::OPSI[self::SEMUA];
    }

    /** Frasa untuk menyebut jendela di samping angka: "hari ini", "7 hari terakhir", "bulan ini", atau "semua waktu". */
    public static function keterangan(?string $kode): string
    {
        return match ($kode ?? self::SEMUA) {
            '24j' => 'hari ini',
            '7h' => '7 hari terakhir',
            'bulan' => 'bulan ini',
            'bulan_lalu' => 'bulan lalu',
            default => 'semua waktu',
        };
    }

    /**
     * Awal jendela saringan dalam hari kalender WIB, sama dengan periode Ringkasan ('24j' = 00.00 hari ini, 7 hari = 00.00 enam
     * hari lalu, Bulan ini = tanggal 1), supaya angka Data Sentimen, Topik, Platform, dan Peta cocok dengan Ringkasan. null = semua waktu.
     */
    public static function mulai(?string $kode): ?\Illuminate\Support\Carbon
    {
        $kini = now('Asia/Jakarta');

        return match ($kode) {
            '24j' => $kini->startOfDay()->utc(),
            '7h' => $kini->subDays(6)->startOfDay()->utc(),
            'bulan' => $kini->startOfMonth()->utc(),
            'bulan_lalu' => $kini->startOfMonth()->subMonthNoOverflow()->utc(),
            default => null,
        };
    }

    /** Akhir jendela, eksklusif; hanya Bulan lalu yang punya (00.00 tanggal 1 bulan ini WIB). null = sampai sekarang. */
    public static function akhir(?string $kode): ?\Illuminate\Support\Carbon
    {
        return $kode === 'bulan_lalu' ? now('Asia/Jakarta')->startOfMonth()->utc() : null;
    }

    /** Pasang jendela kode pada kolom waktu (awal dan, untuk Bulan lalu, akhir). */
    public static function saring($query, string $kolom, ?string $kode)
    {
        return $query->when(self::mulai($kode), fn ($q, $mulai) => $q->where($kolom, '>=', $mulai))
            ->when(self::akhir($kode), fn ($q, $akhir) => $q->where($kolom, '<', $akhir));
    }
}
