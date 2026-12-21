<?php

namespace App\Enums;

/**
 * Peran R1–R5, R9, R10 dari PRD bagian 4. R6–R8 (tingkat Polres) dihapus: Polres menerima instruksi lewat link WhatsApp, bukan akun.
 */
enum PeranKode: string
{
    case SuperAdmin = 'R1';
    case Operator = 'R2';
    case CommandCenter = 'R3';
    case Supervisor = 'R4';
    case PiketSpkt = 'R5';
    case Validator = 'R9';
    case Pimpinan = 'R10';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Operator => 'Operator Pemantau (FlyUp)',
            self::CommandCenter => 'Mabes',
            self::Supervisor => 'Supervisor',
            self::PiketSpkt => 'Piket SPKT',
            self::Validator => 'Validator Independen',
            self::Pimpinan => 'Pimpinan',
        };
    }

    public function deskripsi(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Mengelola akun, konfigurasi, parameter, dan master data.',
            self::Operator => 'Memantau data dan mengelola sumber pantauan di seluruh wilayah.',
            self::CommandCenter => 'Mengawasi alarm, tiket, dan eskalasi di wilayahnya.',
            self::Supervisor => 'Mengawasi dan memeriksa penanganan tiket di wilayahnya.',
            self::PiketSpkt => 'Menerima dan menindaklanjuti tiket di SPKT.',
            self::Validator => 'Memeriksa bukti penyelesaian tiket secara independen.',
            self::Pimpinan => 'Melihat ringkasan dan laporan sebagai pimpinan.',
        };
    }
}
