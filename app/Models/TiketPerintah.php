<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TiketPerintah extends Model
{
    protected $table = 'tiket_perintah';

    protected $fillable = ['tiket_id', 'dari_pengguna_id', 'fungsi', 'instruksi', 'selesai_pada'];

    protected function casts(): array
    {
        return [
            'selesai_pada' => 'datetime',
        ];
    }

    public function tiket(): BelongsTo
    {
        return $this->belongsTo(Tiket::class);
    }
}
