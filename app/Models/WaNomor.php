<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaNomor extends Model
{
    protected $table = 'wa_nomor';

    protected $fillable = ['satuan_id', 'nomor', 'label', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class);
    }

    /** Ubah 0812…, +62 812… atau 62812… ke 62812…; null bila bukan nomor telepon yang wajar. */
    public static function normalisasi(string $nomor): ?string
    {
        $angka = preg_replace('/\D/', '', $nomor);
        $angka = match (true) {
            str_starts_with($angka, '0') => '62'.substr($angka, 1),
            str_starts_with($angka, '8') => '62'.$angka,
            default => $angka,
        };

        return preg_match('/\A62\d{8,13}\z/', $angka) ? $angka : null;
    }
}
