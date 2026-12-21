<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;

class TiketEskalasi extends Model
{
    use AppendOnly;

    protected $table = 'tiket_eskalasi';

    public $timestamps = false;

    protected $fillable = ['tiket_id', 'jenis', 'catatan', 'dibuat_oleh', 'waktu'];

    protected function casts(): array
    {
        return ['waktu' => 'datetime'];
    }
}
