<?php

namespace App\Models;

use App\Enums\StatusTiket;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;

class TiketStatusLog extends Model
{
    use AppendOnly;

    protected $table = 'tiket_status_log';

    public $timestamps = false;

    protected $fillable = ['tiket_id', 'dari', 'ke', 'oleh_pengguna_id', 'catatan', 'waktu'];

    protected function casts(): array
    {
        return [
            'dari' => StatusTiket::class,
            'ke' => StatusTiket::class,
            'waktu' => 'datetime',
        ];
    }
}
