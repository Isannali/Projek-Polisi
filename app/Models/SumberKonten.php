<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SumberKonten extends Model
{
    protected $table = 'sumber_konten';

    /** Kolom kerja internal (sidik duplikat, hasil Autonomus mentah, penanda cek ulang) tidak ikut ke JSON API. */
    protected $hidden = ['hash_konten', 'entitas', 'ringkasan_ai', 'lokasi_ai', 'penilaian_ai', 'penilaian_dicoba_pada', 'nilai_sekarang_pada', 'cek_berisiko_pada', 'cek_ulang', 'cek_ulang_berubah', 'komentar_ditagih', 'asal'];

    protected $fillable = ['platform', 'tautan', 'akun', 'hash_konten', 'teks', 'sentimen', 'skor_sentimen', 'topik', 'entitas', 'impresi', 'impresi_tersedia', 'engagement', 'jumlah_suka', 'jumlah_komentar', 'jumlah_repost', 'gambar_url', 'diambil_pada', 'komentar_negatif', 'komentar_dicek', 'komentar_jumlah_dicek', 'komentar_dicek_pada', 'komentar_positif', 'komentar_ditagih', 'ringkasan_ai', 'lokasi_ai', 'penilaian_ai', 'cek_ulang', 'cek_ulang_berubah', 'asal', 'perlu_polri'];

    protected function casts(): array
    {
        return [
            'impresi' => 'integer',
            'impresi_tersedia' => 'boolean',
            'engagement' => 'integer',
            'jumlah_suka' => 'integer',
            'jumlah_komentar' => 'integer',
            'komentar_negatif' => 'integer',
            'komentar_positif' => 'integer',
            'komentar_ditagih' => 'integer',
            'komentar_dicek' => 'integer',
            'komentar_jumlah_dicek' => 'integer',
            'komentar_dicek_pada' => 'datetime',
            'jumlah_repost' => 'integer',
            'entitas' => 'array',
            'penilaian_ai' => 'array',
            'perlu_polri' => 'boolean',
            'cek_ulang_berubah' => 'boolean',
            'diambil_pada' => 'datetime',
        ];
    }

    public function tautanPublik(): ?string
    {
        $tautan = (string) $this->tautan;
        $host = parse_url($tautan, PHP_URL_HOST);

        return filter_var($tautan, FILTER_VALIDATE_URL)
            && in_array(parse_url($tautan, PHP_URL_SCHEME), ['http', 'https'], true)
            && is_string($host)
            && $host !== 'invalid'
            && ! str_ends_with($host, '.invalid')
            && ! str_ends_with($host, '.test')
                ? $tautan
                : null;
    }

    public function metrik(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MetrikPostingan::class)->orderBy('diambil_pada')->orderBy('id');
    }

    public function koreksi(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(KoreksiSentimen::class, 'sumber_konten_id');
    }

    public function isu(): BelongsToMany
    {
        return $this->belongsToMany(Isu::class, 'mention', 'sumber_konten_id', 'isu_id')
            ->withPivot(['jenis', 'akun_resmi_satuan_id'])
            ->withTimestamps();
    }
}
