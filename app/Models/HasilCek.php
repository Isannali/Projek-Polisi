<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;

class HasilCek extends Model
{
    use AppendOnly;

    /** Pilihan hasil cek. Tidak adanya bukti bukan bukti hoaks, jadi "belum terverifikasi" berdiri sendiri. */
    public const LABEL = [
        'benar' => 'Benar (ada kejadian)',
        'hoax' => 'Hoaks',
        'belum_terverifikasi' => 'Belum terverifikasi',
        'di_luar_kewenangan' => 'Di luar kewenangan',
        'salah_wilayah' => 'Bukan wilayah kami',
    ];

    /** Hasil yang wajib disertai alasan tertulis. */
    public const WAJIB_ALASAN = ['belum_terverifikasi', 'di_luar_kewenangan', 'salah_wilayah'];

    /** Hasil yang membawa tiket ke validasi. "Di luar kewenangan" ikut: validator Polda atau Mabes yang memutuskan. */
    public const HASIL_FINAL = ['benar', 'hoax', 'di_luar_kewenangan'];

    protected $table = 'hasil_cek';

    public $timestamps = false;

    protected $fillable = ['tiket_id', 'hasil', 'alasan', 'dicatat_oleh', 'disposisi_id', 'nama_pencatat', 'nrp_pencatat', 'waktu'];

    protected function casts(): array
    {
        return ['waktu' => 'datetime'];
    }
}
