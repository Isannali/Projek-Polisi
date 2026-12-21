<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KlarifikasiPublikasi extends Model
{
    // Bawaan untuk klarifikasi baru dan saran isian; daftar per klarifikasi bisa ditambah/dihapus.
    public const KANAL = ['Instagram', 'Facebook', 'X', 'TikTok', 'YouTube', 'Threads'];

    public const KANAL_RESMI = 'SENLERT';

    protected $table = 'klarifikasi_publikasi';

    protected $fillable = ['klarifikasi_id', 'kanal', 'tautan', 'tayang_pada', 'jangkauan'];

    protected function casts(): array
    {
        return ['tayang_pada' => 'datetime', 'jangkauan' => 'integer'];
    }

    public function klarifikasi(): BelongsTo
    {
        return $this->belongsTo(KlarifikasiHoaks::class, 'klarifikasi_id');
    }
}
