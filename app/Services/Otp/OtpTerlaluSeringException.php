<?php

namespace App\Services\Otp;

use Carbon\CarbonInterface;
use RuntimeException;

class OtpTerlaluSeringException extends RuntimeException
{
    public function __construct(public readonly CarbonInterface $sampai)
    {
        parent::__construct('Kode verifikasi sudah diminta berulang kali.');
    }
}
