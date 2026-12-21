<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Aduan extends Model
{
    public const STATUS_BELUM_LENGKAP = 'belum_lengkap';

    public const STATUS_LENGKAP = 'lengkap';

    public const STATUS_TIKET = 'menjadi_tiket';

    public const STATUS_DITOLAK = 'ditolak';

    protected $table = 'aduan';

    protected $fillable = [
        'kode', 'kanal', 'nama_pelapor', 'kontak', 'isi', 'lokasi_teks', 'satuan_wilayah_id', 'status',
        'alasan_tolak', 'tiket_id', 'kunci_idempotensi', 'diproses_oleh',
    ];

    /** Kontak pelapor tidak pernah ikut keluar lewat JSON. */
    protected $hidden = ['kontak', 'kunci_idempotensi'];

    protected function casts(): array
    {
        return ['kontak' => 'encrypted'];
    }

    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(Satuan::class, 'satuan_wilayah_id');
    }

    public function tiket(): BelongsTo
    {
        return $this->belongsTo(Tiket::class);
    }

    /** Bagian yang masih kurang: isi minimal 30 karakter dan lokasi (teks atau satuan wilayah). */
    public function kurang(): array
    {
        $kurang = [];

        if (mb_strlen(trim((string) $this->isi)) < 30) {
            $kurang[] = 'isi';
        }

        if (blank($this->lokasi_teks) && ! $this->satuan_wilayah_id) {
            $kurang[] = 'lokasi';
        }

        return $kurang;
    }
}
