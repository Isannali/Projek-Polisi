<?php

namespace App\Services\Akun;

use Carbon\CarbonInterface;
use RuntimeException;

class AkunTerkunciException extends RuntimeException
{
    public function __construct(public readonly CarbonInterface $sampai)
    {
        parent::__construct('Akun terkunci sementara karena terlalu banyak percobaan.');
    }
}
