<?php

namespace App\Enums;

/**
 * Status isu di tangan Operator (PRD bagian 5 fase 3).
 */
enum StatusVerifikasi: string
{
    case Menunggu = 'menunggu';
    case Dikirim = 'dikirim';
    case TidakRelevan = 'tidak_relevan';

    public function label(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu verifikasi',
            self::Dikirim => 'Dikirim sebagai peringatan dini',
            self::TidakRelevan => 'Tidak relevan',
        };
    }
}
