<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TiketDisposisiPerintah extends Model
{
    protected $table = 'tiket_disposisi_perintah';

    protected $fillable = ['disposisi_id', 'urutan', 'teks', 'selesai_pada', 'selesai_oleh', 'ditambah_penerima', 'dihapus_pada'];

    protected function casts(): array
    {
        return ['selesai_pada' => 'datetime', 'dihapus_pada' => 'datetime', 'ditambah_penerima' => 'boolean'];
    }

    public function komentar(): HasMany
    {
        return $this->hasMany(TiketDisposisiPerintahKomentar::class, 'perintah_id')->orderBy('id');
    }

    public function disposisi(): BelongsTo
    {
        return $this->belongsTo(TiketDisposisi::class, 'disposisi_id');
    }
}
