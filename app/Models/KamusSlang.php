<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KamusSlang extends Model
{
    protected $table = 'kamus_slang';

    protected $fillable = ['bentuk', 'baku', 'aktif', 'diubah_oleh'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }
}
