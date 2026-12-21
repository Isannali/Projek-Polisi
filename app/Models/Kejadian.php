<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Kejadian extends Model
{
    protected $table = 'kejadian';

    protected $fillable = ['judul', 'label', 'terakhir_pada', 'topik_besar_id'];

    protected function casts(): array
    {
        return ['terakhir_pada' => 'datetime'];
    }

    public function topikBesar(): BelongsTo
    {
        return $this->belongsTo(TopikBesar::class, 'topik_besar_id');
    }
}
