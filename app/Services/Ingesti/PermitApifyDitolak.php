<?php

namespace App\Services\Ingesti;

use RuntimeException;

/** ApifyBudget menolak run berikutnya (anggaran habis atau tidak dapat diverifikasi); run sisa dilewati. */
class PermitApifyDitolak extends RuntimeException {}
