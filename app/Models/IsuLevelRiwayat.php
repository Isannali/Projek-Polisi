<?php

namespace App\Models;

use App\Enums\LevelIsu;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;

/** Satu perubahan level alert. Ditulis oleh Isu saat levelnya berubah; ikut terhapus bersama alertnya. */
class IsuLevelRiwayat extends Model
{
    use AppendOnly;

    protected $table = 'isu_level_riwayat';

    public $timestamps = false;

    protected $fillable = ['isu_id', 'dari', 'ke', 'alasan', 'dicatat_pada'];

    protected function casts(): array
    {
        return ['dari' => LevelIsu::class, 'ke' => LevelIsu::class, 'dicatat_pada' => 'datetime'];
    }
}
