<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use AppendOnly;

    protected $table = 'audit_log';

    public $timestamps = false;

    protected $fillable = ['pengguna_id', 'aksi', 'entitas', 'entitas_id', 'sebelum', 'sesudah', 'alamat_ip', 'waktu'];

    public function pengguna(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Pengguna::class);
    }

    protected function casts(): array
    {
        return [
            'sebelum' => 'array',
            'sesudah' => 'array',
            'waktu' => 'datetime',
        ];
    }
}
