<?php

namespace App\Contracts;

use App\Models\Pengguna;

/**
 * Pengirim kode OTP ke pengguna. Implementasi (WhatsApp, SMS, dan lain-lain) belum dipilih.
 * Implementasi tidak boleh mencatat $kode ke log maupun pesan galat.
 */
interface PengirimOtp
{
    public function send(Pengguna $pengguna, string $kode): void;
}
