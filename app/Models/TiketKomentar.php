<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TiketKomentar extends Model
{
    use AppendOnly;

    protected $table = 'tiket_komentar';

    public $timestamps = false;

    protected $fillable = ['tiket_id', 'pengguna_id', 'isi', 'waktu'];

    protected function casts(): array
    {
        return ['waktu' => 'datetime'];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class);
    }
}
