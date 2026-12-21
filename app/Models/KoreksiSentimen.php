<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu koreksi manusia dari bukan-negatif ke negatif; hasil asli Autonomus tidak ditimpa (lihat SumberKonten::penilaian_ai). */
class KoreksiSentimen extends Model
{
    protected $table = 'koreksi_sentimen';

    protected $fillable = ['sumber_konten_id', 'isu_id', 'dari_sentimen', 'dari_skor', 'ke_skor', 'alasan', 'oleh_id'];

    public function sumber(): BelongsTo
    {
        return $this->belongsTo(SumberKonten::class, 'sumber_konten_id');
    }

    public function oleh(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'oleh_id');
    }

    /**
     * Hitungan koreksi untuk Sistem › Autonomus: 7 hari terakhir, seluruhnya, dan asal sentimen sebelum dikoreksi
     * (seluruhnya). Bahan perbaikan aturan Autonomus dan latih ulang CNN.
     *
     * @return array{tujuh_hari: int, semua: int, per_asal: array{belum_dinilai: int, netral: int, positif: int, lain: int}}
     */
    public static function ringkasan(): array
    {
        $asal = self::query()->selectRaw('dari_sentimen, count(*) as jumlah')->groupBy('dari_sentimen')->pluck('jumlah', 'dari_sentimen');
        $belum = (int) self::query()->whereNull('dari_sentimen')->count();

        return [
            'tujuh_hari' => self::query()->where('created_at', '>=', now()->subDays(7))->count(),
            'semua' => (int) $asal->sum(),
            'per_asal' => ['belum_dinilai' => $belum, 'netral' => (int) ($asal['netral'] ?? 0), 'positif' => (int) ($asal['positif'] ?? 0), 'lain' => (int) ($asal['lain'] ?? 0)],
        ];
    }
}
