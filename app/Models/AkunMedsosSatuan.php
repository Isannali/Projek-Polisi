<?php

namespace App\Models;

use App\Services\Ingesti\AkunResmi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu akun media sosial resmi milik satuan (Mabes, Polda, Polres); dibaca pengambilan postingan lewat AkunResmi. */
class AkunMedsosSatuan extends Model
{
    protected $table = 'akun_medsos_satuan';

    protected $fillable = ['satuan_id', 'platform', 'handle'];

    protected static function booted(): void
    {
        // Pembaca dipanggil per item di putaran ingest, jadi daftarnya di-cache dan dibuang tiap ada perubahan.
        static::saved(fn () => AkunResmi::lupakan());
        static::deleted(fn () => AkunResmi::lupakan());
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class);
    }
}
