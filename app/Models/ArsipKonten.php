<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArsipKonten extends Model
{
    protected $table = 'arsip_konten';

    protected $fillable = ['periode', 'jumlah_postingan', 'jumlah_komentar', 'sha256', 'diunduh_pada', 'diunduh_oleh', 'dihapus_pada', 'dihapus_oleh'];

    protected function casts(): array
    {
        return ['diunduh_pada' => 'datetime', 'dihapus_pada' => 'datetime'];
    }

    public function pengunduh(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'diunduh_oleh');
    }

    public function penghapus(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dihapus_oleh');
    }
}
