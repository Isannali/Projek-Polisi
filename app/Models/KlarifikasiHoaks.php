<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KlarifikasiHoaks extends Model
{
    public const STATUS_DRAF = 'draf';

    public const STATUS_DIKIRIM = 'dikirim';

    protected $table = 'klarifikasi_hoaks';

    protected $fillable = ['tiket_id', 'judul', 'fakta', 'status', 'diubah_oleh', 'klaim', 'ajakan', 'tampil_gambar', 'teks_flyer'];

    protected $casts = ['tampil_gambar' => 'boolean', 'teks_flyer' => 'array'];

    public function tiket(): BelongsTo
    {
        return $this->belongsTo(Tiket::class);
    }

    public function publikasi(): HasMany
    {
        return $this->hasMany(KlarifikasiPublikasi::class, 'klarifikasi_id');
    }
}
