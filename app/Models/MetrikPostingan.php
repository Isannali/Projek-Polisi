<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MetrikPostingan extends Model
{
    protected $table = 'metrik_postingan';

    public $timestamps = false;

    protected $fillable = ['sumber_konten_id', 'diambil_pada', 'impresi', 'engagement', 'lonjakan', 'komentar_negatif'];

    protected function casts(): array
    {
        return ['diambil_pada' => 'datetime', 'impresi' => 'integer', 'engagement' => 'integer', 'lonjakan' => 'boolean', 'komentar_negatif' => 'integer'];
    }
}
