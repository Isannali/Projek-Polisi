<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;

class KataKunciRiwayat extends Model
{
    use AppendOnly;

    protected $table = 'kata_kunci_riwayat';

    public $timestamps = false;

    protected $fillable = ['kata_kunci_id', 'kelompok', 'kata', 'aktif', 'versi', 'diubah_oleh', 'dicatat_pada'];

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
            'dicatat_pada' => 'datetime',
        ];
    }
}
