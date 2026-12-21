<?php

namespace App\Models;

use App\Enums\StatusVerifikasi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu perubahan status verifikasi alert beserta alasan dan pelakunya (null = sistem). Ikut terhapus bersama alertnya. */
class IsuStatusRiwayat extends Model
{
    protected $table = 'isu_status_riwayat';

    public $timestamps = false;

    protected $fillable = ['isu_id', 'dari', 'ke', 'alasan', 'oleh_id', 'dicatat_pada'];

    protected function casts(): array
    {
        return ['dari' => StatusVerifikasi::class, 'ke' => StatusVerifikasi::class, 'dicatat_pada' => 'datetime'];
    }

    public function oleh(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'oleh_id');
    }
}
