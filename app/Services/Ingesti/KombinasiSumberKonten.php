<?php

namespace App\Services\Ingesti;

use App\Contracts\SumberKontenAdapter;
use App\Enums\Platform;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

/**
 * Satu sumber untuk semua platform: berita (media_online) dari Google News RSS, dan media sosial dari layanan pengambilan data.
 * Platform yang belum punya aktor atau adapter dilewati oleh adapter yang melayaninya.
 */
class KombinasiSumberKonten implements SumberKontenAdapter
{
    public function __construct(
        private readonly ApifySumberKonten $apify,
        private readonly GoogleNewsSumberKonten $beritaGoogle,
    ) {}

    /**
     * @return array<int, array{tautan: string, akun: ?string, teks: string, impresi: int, engagement: int, diambil_pada: CarbonInterface, akun_resmi: bool, jenis: string}>
     */
    public function cari(string $kataKunci, Platform $platform, CarbonInterface $sejak): array
    {
        if ($platform === Platform::MediaOnline) {
            return $this->beritaGoogle->cari($kataKunci, $platform, $sejak);
        }

        // Satu platform yang gagal (misalnya kredit pengambilan data habis) tidak menghentikan siklus untuk platform lain.
        try {
            return $this->apify->cari($kataKunci, $platform, $sejak);
        } catch (\RuntimeException $galat) {
            Log::error("Pengambilan {$platform->value} untuk kata kunci \"{$kataKunci}\" gagal: ".$galat->getMessage());

            return [];
        }
    }
}
