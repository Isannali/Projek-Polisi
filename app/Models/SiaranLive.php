<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiaranLive extends Model
{
    protected $table = 'siaran_live';

    protected $fillable = ['platform', 'akun', 'id_siaran', 'judul', 'tautan', 'penonton', 'komentar_dicek', 'komentar_negatif',
        'contoh_negatif', 'mulai_pada', 'terakhir_pada', 'selesai_pada', 'diperingatkan_pada'];

    protected function casts(): array
    {
        return ['penonton' => 'integer', 'komentar_dicek' => 'integer', 'komentar_negatif' => 'integer', 'contoh_negatif' => 'array',
            'mulai_pada' => 'datetime', 'terakhir_pada' => 'datetime', 'selesai_pada' => 'datetime', 'diperingatkan_pada' => 'datetime'];
    }
}
