<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Berita kegiatan untuk halaman /kegiatan/{slug}. Tidak dihapus; status `tampil` mengatur publikasi.
 */
class Berita extends Model
{
    protected $table = 'berita';

    protected $fillable = ['slug', 'judul', 'ringkasan', 'tanggal', 'sumber', 'isi', 'foto_path', 'urutan', 'tampil', 'diubah_oleh'];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'tampil' => 'boolean',
            'urutan' => 'integer',
        ];
    }

    /** Lokasi berkas foto tidak dikirim ke klien; foto diakses lewat route berita.foto. */
    protected $hidden = ['foto_path'];

    public function scopeTampil(Builder $query): Builder
    {
        return $query->where('tampil', true)->orderBy('urutan')->orderBy('id');
    }
}
