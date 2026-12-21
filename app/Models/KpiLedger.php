<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;

class KpiLedger extends Model
{
    use AppendOnly;

    protected $table = 'kpi_ledger';

    public $timestamps = false;

    protected $fillable = [
        'tiket_id', 'satuan_id', 'urutan_tutup', 'jenis', 'versi_kebijakan', 'ditugaskan_pada',
        'diterima_pada', 'bukti_pada', 'ditutup_pada', 'durasi_detik', 'poin', 'oleh_pengguna_id', 'waktu',
    ];

    protected function casts(): array
    {
        return [
            'ditugaskan_pada' => 'datetime',
            'diterima_pada' => 'datetime',
            'bukti_pada' => 'datetime',
            'ditutup_pada' => 'datetime',
            'waktu' => 'datetime',
            'durasi_detik' => 'integer',
            'poin' => 'integer',
        ];
    }
}
