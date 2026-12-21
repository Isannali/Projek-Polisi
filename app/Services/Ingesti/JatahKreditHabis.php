<?php

namespace App\Services\Ingesti;

use RuntimeException;

/**
 * Jatah kredit SAS (per jam, per platform, per hari, manual, atau pantau live) sudah habis. Ini batas yang bekerja,
 * bukan kerusakan, jadi tidak dihitung PencatatGalat. Penolakan lain (token, akun tidak bisa dicek) tetap RuntimeException biasa.
 */
class JatahKreditHabis extends RuntimeException {}
