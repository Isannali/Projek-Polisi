<?php

namespace App\Services\Otp;

use App\Contracts\PengirimOtp;
use App\Models\Pengguna;

class PengirimOtpNonaktif implements PengirimOtp
{
    public function send(Pengguna $pengguna, string $kode): void
    {
        throw new OtpTidakTersediaException('Kode verifikasi belum bisa dikirim, jadi Anda belum bisa masuk. Hubungi admin Pusdatin.');
    }
}
