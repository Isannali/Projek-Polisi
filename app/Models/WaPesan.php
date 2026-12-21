<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaPesan extends Model
{
    protected $table = 'wa_pesan';

    protected $fillable = ['wa_nomor_id', 'id_eksternal', 'isi', 'diterima_pada', 'tiket_id', 'dilekatkan_oleh'];

    protected function casts(): array
    {
        return ['diterima_pada' => 'datetime'];
    }

    public function nomor(): BelongsTo
    {
        return $this->belongsTo(WaNomor::class, 'wa_nomor_id');
    }

    public function tiket(): BelongsTo
    {
        return $this->belongsTo(Tiket::class);
    }
}
