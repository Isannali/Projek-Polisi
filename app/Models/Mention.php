<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Mention extends Model
{
    protected $table = 'mention';

    protected $fillable = ['isu_id', 'sumber_konten_id', 'jenis', 'akun_resmi_satuan_id'];

    public function isu(): BelongsTo
    {
        return $this->belongsTo(Isu::class);
    }

    public function sumber(): BelongsTo
    {
        return $this->belongsTo(SumberKonten::class, 'sumber_konten_id');
    }
}
