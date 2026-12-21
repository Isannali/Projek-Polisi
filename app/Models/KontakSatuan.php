<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nomor telepon satu bagian di satuan, dipakai tombol WhatsApp link penanganan. */
class KontakSatuan extends Model
{
    protected $table = 'kontak_satuan';

    protected $fillable = ['satuan_id', 'nama', 'bagian', 'telepon', 'utama'];

    protected function casts(): array
    {
        return ['utama' => 'boolean'];
    }

    /** Label tampil: "Bripda Angga · Humas", jatuh ke bagian atau nama saja; null bila keduanya kosong. */
    public function label(): ?string
    {
        return collect([$this->nama, $this->bagian])->filter(fn ($v) => filled($v))->join(' · ') ?: null;
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class);
    }

    public function nomorWa(): ?string
    {
        return Satuan::keNomorWa($this->telepon);
    }
}
