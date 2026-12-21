<?php

namespace App\Support;

use App\Services\Ingesti\JatahKreditHabis;
use Illuminate\Support\Facades\Cache;

/**
 * Pelacak galat tanpa layanan luar: tiap galat yang dilaporkan Laravel dihitung per jam, dan ews:cek-kesehatan memberi
 * tahu Super Admin bila jumlahnya melewati ambang. Rincian galat tetap di log; di sini hanya hitungan dan satu contoh.
 * shortcut: hitungan per jam di cache, tanpa pengelompokan atau riwayat; pasang Sentry atau sejenisnya bila perlu jejak tumpukan per galat.
 */
class PencatatGalat
{
    public const AMBANG_PER_JAM = 5;

    public static function catat(\Throwable $e): void
    {
        // Pelanggaran aturan bisnis dijawab dengan pesan ke pengguna; itu bukan kerusakan.
        if ($e instanceof \DomainException) {
            return;
        }
        // Jatah kredit habis itu batas yang bekerja. Penolakan lain (token, akun tidak bisa dicek) tetap dihitung.
        if ($e instanceof JatahKreditHabis || $e->getPrevious() instanceof JatahKreditHabis) {
            return;
        }
        // Kode keluar 1 dari ews:cek-kesehatan berarti "ada masalah", yang sudah diberitahukan. Kalau laporan penjadwal
        // atasnya ikut dihitung (4 per jam), peringatan menahan dirinya sendiri.
        // shortcut: mencocokkan teks pesan Laravel (ScheduleRunCommand); periksa lagi bila Laravel naik versi besar.
        if (str_contains($e->getMessage(), 'ews:cek-kesehatan] failed with exit code')) {
            return;
        }
        try {
            $kunci = self::kunci(now()->format('YmdH'));
            Cache::add($kunci, 0, now()->addHours(3));
            Cache::increment($kunci);
            Cache::put($kunci.'.contoh', class_basename($e).': '.mb_substr($e->getMessage(), 0, 160).' ('.basename($e->getFile()).':'.$e->getLine().')', now()->addHours(3));
        } catch (\Throwable) {
            // Cache mati (misalnya database putus) tidak boleh menutupi galat aslinya.
        }
    }

    /** Jumlah galat dan contoh terakhir pada jam berjalan ditambah jam sebelumnya. @return array{jumlah: int, contoh: ?string} */
    public static function terkini(): array
    {
        [$ini, $lalu] = [self::kunci(now()->format('YmdH')), self::kunci(now()->subHour()->format('YmdH'))];

        return ['jumlah' => (int) Cache::get($ini, 0) + (int) Cache::get($lalu, 0), 'contoh' => Cache::get($ini.'.contoh') ?? Cache::get($lalu.'.contoh')];
    }

    private static function kunci(string $jam): string
    {
        return 'ews.galat.'.$jam;
    }
}
