<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TiketBukti extends Model
{
    use AppendOnly;

    protected $table = 'tiket_bukti';

    public $timestamps = false;

    protected $fillable = ['tiket_id', 'jenis', 'berkas_path', 'tautan', 'sha256', 'diunggah_oleh', 'waktu', 'tahap', 'disposisi_id', 'nama_pengunggah', 'nrp_pengunggah', 'tindakan', 'komentar'];

    /** Lokasi berkas tidak dikirim ke klien. */
    protected $hidden = ['berkas_path'];

    public function scopePenyelesaianLengkap(Builder $query): Builder
    {
        return $query->where('tahap', 'penyelesaian')
            ->where('berkas_path', '<>', '')
            // Tautan opsional sejak 1 Des 2026: penyelesaian cukup berkas dan jenis tindakan.
            ->whereIn('tindakan', array_keys(config('ews.jenis_tindakan')));
    }

    public function labelTahap(): string
    {
        return $this->tahap === 'penyelesaian' ? 'Bukti penanganan akhir' : 'Bukti penanganan awal';
    }

    /** Parameter pembeda URL berkas: path berubah saat berkas diganti, jadi cache gambar lama tidak dipakai. */
    public function versi(): string
    {
        return substr(md5((string) $this->berkas_path), 0, 10);
    }

    public function disposisi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(TiketDisposisi::class, 'disposisi_id');
    }

    public function pengunggah(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'diunggah_oleh');
    }

    /** @return list<string> */
    public function daftarTautan(): array
    {
        return is_string($this->tautan) && preg_match('#^https?://#i', $this->tautan) ? [$this->tautan] : [];
    }

    /** Nama platform dari host, atau host tanpa "www." bila tidak dikenal. */
    public static function labelTautan(string $url): string
    {
        $host = strtolower(preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST)));
        $platform = [
            'tiktok.com' => 'TikTok', 'instagram.com' => 'Instagram', 'facebook.com' => 'Facebook', 'fb.watch' => 'Facebook',
            'x.com' => 'X', 'twitter.com' => 'X', 'youtube.com' => 'YouTube', 'youtu.be' => 'YouTube',
        ];
        foreach ($platform as $domain => $nama) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return $nama;
            }
        }

        return $host;
    }

    protected function casts(): array
    {
        return ['waktu' => 'datetime', 'diubah_pada' => 'datetime'];
    }
}
