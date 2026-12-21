<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\Pengguna;
use Illuminate\Support\Facades\Request;

class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $sebelum
     * @param  array<string, mixed>|null  $sesudah
     */
    public function catat(?Pengguna $pelaku, string $aksi, string $entitas, ?int $entitasId, ?array $sebelum = null, ?array $sesudah = null): AuditLog
    {
        return AuditLog::create([
            'pengguna_id' => $pelaku?->id,
            'aksi' => $aksi,
            'entitas' => $entitas,
            'entitas_id' => $entitasId,
            'sebelum' => $sebelum,
            'sesudah' => $sesudah,
            'alamat_ip' => Request::ip(),
            'waktu' => now(),
        ]);
    }
}
