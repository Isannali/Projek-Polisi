<?php

namespace App\Services\Otp;

use App\Contracts\PengirimOtp;
use App\Models\Pengguna;
use Illuminate\Support\Facades\Log;

/**
 * Driver pengembangan. Hanya mencatat bahwa kode dibuat; nilai kode sengaja tidak ditulis ke log.
 */
class PengirimOtpLog implements PengirimOtp
{
    public function send(Pengguna $pengguna, string $kode): void
    {
        Log::info('Kode verifikasi dibuat (driver log, kode tidak dicatat).', ['pengguna_id' => $pengguna->id]);
    }
}
