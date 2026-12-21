<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AmbangLevel extends Model
{
    protected $table = 'ambang_level';

    protected $fillable = ['versi', 'level', 'batas_bawah', 'berlaku_dari'];

    protected function casts(): array
    {
        return [
            'batas_bawah' => 'integer',
            'berlaku_dari' => 'datetime',
        ];
    }
}
