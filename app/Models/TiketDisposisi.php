<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TiketDisposisi extends Model
{
    protected $table = 'tiket_disposisi';

    protected $fillable = [
        'tiket_id', 'satuan_id', 'bagian', 'instruksi', 'token_hash', 'kedaluwarsa_pada',
        'dicabut_pada', 'dibuka_pada', 'nama_petugas', 'nrp', 'dibuat_oleh', 'induk_id', 'token_enkripsi',
    ];

    protected $hidden = ['token_hash', 'token_enkripsi'];

    protected function casts(): array
    {
        return [
            'kedaluwarsa_pada' => 'datetime', 'dicabut_pada' => 'datetime',
            'dibuka_pada' => 'datetime', 'dikirim_ulang_pada' => 'datetime', 'token_enkripsi' => 'encrypted',
        ];
    }

    public function tiket(): BelongsTo
    {
        return $this->belongsTo(Tiket::class);
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class);
    }

    public function bukti(): HasMany
    {
        return $this->hasMany(TiketBukti::class, 'disposisi_id')->orderBy('id');
    }

    /** Langkah yang masih berlaku (yang dihapus penerima tidak ikut). */
    public function perintah(): HasMany
    {
        return $this->perintahSemua()->whereNull('dihapus_pada');
    }

    /** Termasuk langkah yang dihapus penerima, untuk halaman pantau. */
    public function perintahSemua(): HasMany
    {
        return $this->hasMany(TiketDisposisiPerintah::class, 'disposisi_id')->orderBy('urutan')->orderBy('id');
    }

    public function anak(): HasMany
    {
        return $this->hasMany(self::class, 'induk_id')->orderBy('id');
    }

    /** Nomor bagian bila terdaftar di kontak satuan, selain itu nomor satuan. */
    public function nomorWa(): ?string
    {
        $kontak = $this->bagian === null ? null
            : KontakSatuan::where('satuan_id', $this->satuan_id)->whereRaw('lower(bagian) = ?', [mb_strtolower($this->bagian)])->first();

        return $kontak?->nomorWa() ?? $this->satuan->nomorWa();
    }

    public function penerima(): string
    {
        return ($this->bagian ? $this->bagian.', ' : '').$this->satuan->nama;
    }

    public function aktif(): bool
    {
        return $this->dicabut_pada === null && $this->kedaluwarsa_pada->isFuture();
    }

    /** Alamat link yang masih berlaku; null untuk link lama (token hanya tersimpan sebagai hash), dicabut, atau kedaluwarsa. */
    public function url(): ?string
    {
        return $this->aktif() && $this->token_enkripsi ? url('/p/'.$this->token_enkripsi) : null;
    }

    /** Status tampilan untuk pemantau, dari bukti yang sudah masuk. Memakai relasi `bukti`. */
    public function statusPantau(): string
    {
        return match (true) {
            $this->dicabut_pada !== null => 'Dicabut',
            $this->bukti->contains('tahap', 'penyelesaian') => 'Selesai diunggah',
            $this->bukti->contains('tahap', 'respons') => 'Sudah merespons',
            $this->anak->whereNull('dicabut_pada')->isNotEmpty() => 'Diteruskan',
            ! $this->kedaluwarsa_pada->isFuture() => 'Kedaluwarsa',
            $this->dibuka_pada !== null => 'Link dibuka',
            default => 'Belum dibuka',
        };
    }
}
