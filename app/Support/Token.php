<?php

namespace App\Support;

use App\Services\Konfigurasi\ParameterService;

/**
 * Pengguna hanya melihat "kredit" (di kode: token), tidak pernah rupiah, USD, atau kurs. Penyimpanan dan hitungan anggaran
 * tetap dalam rupiah/USD; kelas ini satu-satunya tempat konversinya.
 */
final class Token
{
    public static function dariRupiah(int|float $rupiah): int
    {
        return (int) round($rupiah / self::rupiahPerToken());
    }

    public static function dariUsd(float $usd): int
    {
        return self::dariRupiah($usd * self::kurs());
    }

    public static function keRupiah(int $token): int
    {
        return $token * self::rupiahPerToken();
    }

    /** Tidak dibulatkan ke sen agar token yang disimpan kembali utuh saat ditampilkan. */
    public static function keUsd(int $token): float
    {
        return self::keRupiah($token) / self::kurs();
    }

    /** "20.000 kredit"; jumlah bukan nol yang terlalu kecil untuk dibulatkan ditulis "<1 token". */
    public static function format(int|float $token): string
    {
        $bulat = (int) round($token);
        if ($bulat === 0 && $token > 0) {
            return '<1 kredit';
        }

        return number_format($bulat, 0, ',', '.').' kredit';
    }

    private static function rupiahPerToken(): int
    {
        return max(1, (int) config('ews.token.rupiah_per_token', 100));
    }

    private static function kurs(): float
    {
        return max(1.0, (float) app(ParameterService::class)->nilai('apify_kurs_idr_per_usd'));
    }
}
