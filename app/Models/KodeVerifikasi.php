<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['pengguna_id', 'tantangan', 'kode_hash', 'kadaluarsa_pada', 'percobaan', 'dipakai_pada'])]
#[Hidden(['kode_hash'])]
class KodeVerifikasi extends Model
{
    protected $table = 'kode_verifikasi';

    protected function casts(): array
    {
        return [
            'kadaluarsa_pada' => 'datetime',
            'dipakai_pada' => 'datetime',
            'percobaan' => 'integer',
        ];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class);
    }
}
