<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenugasanPeran extends Model
{
    protected $table = 'pengguna_peran';

    public $timestamps = false;

    protected $fillable = ['pengguna_id', 'peran_id', 'cakupan_satuan_id', 'berlaku_sampai'];

    protected static function booted(): void
    {
        static::saved(fn () => Pengguna::lupakanPeran());
        static::deleted(fn () => Pengguna::lupakanPeran());
    }

    protected function casts(): array
    {
        return ['berlaku_sampai' => 'datetime'];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class);
    }

    public function peran(): BelongsTo
    {
        return $this->belongsTo(Peran::class);
    }

    public function cakupan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class, 'cakupan_satuan_id');
    }
}
