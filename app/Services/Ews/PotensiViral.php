<?php

namespace App\Services\Ews;

use Carbon\CarbonInterface;

/**
 * Rumus potensi viral satu postingan (9 Des 2026), dipakai kartu Data Potensi Viral di Ringkasan dan Laporan pagi.
 * Laju = angka sekarang ÷ umur sejak terbit (jam, minimal 1). Perkiraan = angka sekarang + laju × config('ews.pantau.proyeksi_jam').
 * Persen = perkiraan ÷ batas viral, yang terbesar dari interaksi dan tayangan. Potensi viral bila ditandai Autonomus perlu ditangani
 * Polri, belum viral, dan persen ≥ 100 atau Pantau viral menandainya naik cepat. Postingan yang terambil sebelum sempat dicek ulang tetap terbaca dari lajunya.
 */
class PotensiViral
{
    /** @return array{persen: float, jam_viral: ?float} jam_viral = perkiraan jam sampai interaksi atau tayangan (yang lebih dulu) mencapai batas viral pada laju sekarang. */
    public static function hitung(int $interaksi, ?int $tayangan, CarbonInterface $terbit, CarbonInterface $sekarang, int $batasInteraksi, int $batasTayangan): array
    {
        $jam = (int) config('ews.pantau.proyeksi_jam');
        // Waktu terbit yang tidak terbaca disimpan sebagai waktu ambil, jadi umur minimal 1 jam supaya laju tidak melambung.
        $umur = max(1.0, $terbit->diffInMinutes($sekarang, true) / 60);
        $perkiraan = fn (int $n) => $n + $n / $umur * $jam;
        $persen = $perkiraan($interaksi) / max(1, $batasInteraksi);
        if ($tayangan !== null) {
            $persen = max($persen, $perkiraan($tayangan) / max(1, $batasTayangan));
        }

        $jamKe = fn (?int $n, int $batas) => $n > 0 ? max(0, $batas - $n) / ($n / $umur) : null;
        $jamViral = array_filter([$jamKe($interaksi, $batasInteraksi), $jamKe($tayangan, $batasTayangan)], fn ($j) => $j !== null);

        return ['persen' => round($persen * 100, 1), 'jam_viral' => $jamViral === [] ? null : min($jamViral)];
    }
}
