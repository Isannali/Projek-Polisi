<?php

namespace App\Enums;

/**
 * Level Potensi Viral (PRD bagian 8.2). Tinggi dan Kritis masuk antrean Operator.
 */
enum LevelIsu: string
{
    case Rendah = 'rendah';
    case Sedang = 'sedang';
    case Tinggi = 'tinggi';
    case Kritis = 'kritis';

    public function label(): string
    {
        return match ($this) {
            self::Rendah => 'Rendah',
            self::Sedang => 'Sedang',
            self::Tinggi => 'Tinggi',
            self::Kritis => 'Kritis',
        };
    }

    /** Kelas badge bersama (tokens.css) supaya warna level sama di semua halaman. */
    public function kelasBadge(): string
    {
        return match ($this) {
            self::Rendah => 'badge-low',
            self::Sedang => 'badge-medium',
            self::Tinggi => 'badge-high',
            self::Kritis => 'badge-critical',
        };
    }

    /** Warna isi level di Ringkasan (sama dengan donat Alert per level dan bilah level). */
    public function warna(): string
    {
        return match ($this) {
            self::Rendah => '#16A34A',
            self::Sedang => '#EAB308',
            self::Tinggi => '#EA580C',
            self::Kritis => '#DC2626',
        };
    }

    public function urutan(): int
    {
        return match ($this) {
            self::Rendah => 0,
            self::Sedang => 1,
            self::Tinggi => 2,
            self::Kritis => 3,
        };
    }
}
