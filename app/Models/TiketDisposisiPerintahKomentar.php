<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TiketDisposisiPerintahKomentar extends Model
{
    protected $table = 'tiket_disposisi_perintah_komentar';

    protected $fillable = ['perintah_id', 'teks', 'penulis'];

    public function perintah(): BelongsTo
    {
        return $this->belongsTo(TiketDisposisiPerintah::class, 'perintah_id');
    }
}
