<?php

namespace App\Services\Otp;

use DomainException;

/**
 * Kode salah, kedaluwarsa, sudah dipakai, atau tantangan sudah mati. Pesannya aman ditampilkan ke pengguna.
 */
class OtpException extends DomainException {}
