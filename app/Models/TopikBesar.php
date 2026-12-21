<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TopikBesar extends Model
{
    protected $table = 'topik_besar';

    protected $fillable = ['judul', 'label', 'terakhir_pada'];

    protected function casts(): array
    {
        return ['terakhir_pada' => 'datetime'];
    }

    public function kasus(): HasMany
    {
        return $this->hasMany(Kejadian::class, 'topik_besar_id');
    }
}
