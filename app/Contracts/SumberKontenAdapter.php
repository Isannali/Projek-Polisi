<?php

namespace App\Contracts;

use App\Enums\Platform;
use Carbon\CarbonInterface;

/**
 * Adapter pengambilan konten publik (PRD bagian 12). Implementasi harus memakai API resmi
 * atau penyedia data, bukan akun privat.
 */
interface SumberKontenAdapter
{
    /**
     * Jenis mention: langsung (ke akun resmi Polda/Polres), tag, reply, komentar, atau lonjakan.
     *
     * Count metrics stay null when a provider does not return them; zero means a provider returned zero.
     * @return iterable<int, array{tautan: string, akun: ?string, teks: string, judul?: string, impresi: int, engagement: int, suka?: ?int, komentar?: ?int, diambil_pada: CarbonInterface, akun_resmi: bool, jenis: string}>
     */
    public function cari(string $kataKunci, Platform $platform, CarbonInterface $sejak): iterable;
}
