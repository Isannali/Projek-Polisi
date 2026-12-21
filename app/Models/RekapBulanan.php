<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RekapBulanan extends Model
{
    protected $table = 'rekap_bulanan';

    public $timestamps = false;

    protected $fillable = ['periode', 'satuan_id', 'berkas_path', 'sha256', 'ringkasan', 'dibuat_oleh', 'dibuat_pada'];

    protected function casts(): array
    {
        return [
            'ringkasan' => 'array',
            'dibuat_pada' => 'datetime',
        ];
    }

    public function penyusun(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dibuat_oleh');
    }
}
