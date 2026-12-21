<?php

namespace App\Enums;

/**
 * Fungsi di Polres yang menerima tiket sesuai jenis isu (slide alur langkah 5).
 */
enum FungsiPolres: string
{
    case ItwasdaPropam = 'itwasda_propam';
    // Kode lama gabungan Sus/Um dipertahankan agar tiket lama tetap terbaca; kini berarti Reskrimum.
    case DitreskrimSusUm = 'ditreskrim_sus_um';
    case Ditreskrimsus = 'ditreskrimsus';
    case Intelkam = 'intelkam';
    case Ditlantas = 'ditlantas';
    case Ditsamapta = 'ditsamapta';
    case Ditresnarkoba = 'ditresnarkoba';
    case Bidhumas = 'bidhumas';

    public function label(): string
    {
        return match ($this) {
            self::ItwasdaPropam => 'ITWASDA & PROPAM',
            self::DitreskrimSusUm => 'DITRESKRIMUM',
            self::Ditreskrimsus => 'DITRESKRIMSUS',
            self::Intelkam => 'DITINTELKAM',
            self::Ditlantas => 'DITLANTAS',
            self::Ditsamapta => 'DITSAMAPTA',
            self::Ditresnarkoba => 'DITRESNARKOBA',
            self::Bidhumas => 'BIDHUMAS',
        };
    }

    /** Direktorat ada di Polda; di Polres dan Polsek namanya satuan. */
    public function labelUntuk(?string $jenisSatuan): string
    {
        if (! in_array($jenisSatuan, ['polres', 'polresta', 'polrestabes', 'polsek'], true)) {
            return $this->label();
        }

        return match ($this) {
            self::ItwasdaPropam => 'SIWAS & SIPROPAM',
            self::DitreskrimSusUm => 'SATRESKRIM',
            self::Ditreskrimsus => 'SATRESKRIM (TIPIDTER)',
            self::Intelkam => 'SATINTELKAM',
            self::Ditlantas => 'SATLANTAS',
            self::Ditsamapta => 'SATSAMAPTA',
            self::Ditresnarkoba => 'SATRESNARKOBA',
            self::Bidhumas => 'SIHUMAS',
        };
    }

    public function keterangan(): string
    {
        return match ($this) {
            self::ItwasdaPropam => 'Pelanggaran personel',
            self::DitreskrimSusUm => 'Tindak pidana umum',
            self::Ditreskrimsus => 'Tindak pidana khusus: siber, korupsi, ekonomi, lingkungan',
            self::Intelkam => 'Konflik sosial',
            self::Ditlantas => 'Kamseltibcarlantas',
            self::Ditsamapta => 'Permintaan pengaturan, penjagaan, dan patroli',
            self::Ditresnarkoba => 'Narkoba',
            self::Bidhumas => 'Klarifikasi dan publikasi',
        };
    }
}
