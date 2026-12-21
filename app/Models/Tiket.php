<?php

namespace App\Models;

use App\Enums\StatusTiket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tiket extends Model
{
    protected $table = 'tiket';

    protected $fillable = [
        'nomor', 'isu_id', 'satuan_tujuan_id', 'status', 'tingkat_urgensi', 'ringkasan', 'wilayah_teks',
        'rekomendasi_awal', 'pic_pengguna_id', 'sla_batas_at', 'sla_sisa_detik', 'dibuat_oleh', 'ditutup_pada', 'ditutup_oleh',
        'poin_respons', 'poin_penyelesaian', 'capture_path', 'sla_peringatan_pada', 'kolaborasi_media', 'fungsi', 'dialihkan_pada', 'token_pantau',
        'minta_alih_pada', 'minta_alih_oleh', 'minta_alih_usul_id', 'minta_alih_alasan', 'teruskan_dari_satuan_id',
        'saran_disposisi', 'saran_disposisi_pada',
    ];

    public function waPesan(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WaPesan::class)->orderBy('diterima_pada');
    }

    /** Batas waktu sedang dijeda (menunggu validasi atau sudah tertangani): sisa detik tersimpan, batas kosong. */
    public function dijeda(): bool
    {
        return $this->sla_batas_at === null && $this->sla_sisa_detik !== null;
    }

    /** Teks status jeda untuk tampilan. `$ringkas` untuk sel daftar yang sempit. Null bila tidak dijeda. */
    public function labelJeda(bool $ringkas = false): ?string
    {
        if (! $this->dijeda()) {
            return null;
        }

        $menit = intdiv($this->sla_sisa_detik, 60);
        $sisa = $this->sla_sisa_detik < 0 ? \App\Support\Zona::durasi($menit, true) : 'sisa '.\App\Support\Zona::durasi($menit);
        $awal = $this->status === StatusTiket::Tertangani ? 'Waktu dihentikan' : ($ringkas ? 'Dijeda' : 'Dijeda, menunggu validasi');

        return $awal.' · '.$sisa;
    }

    /** Terlambat: saat dijeda, sisa waktu sudah negatif; selain itu bandingkan waktu tutup (atau sekarang) dengan batas. */
    public function lewatBatas(): bool
    {
        if ($this->dijeda()) {
            return $this->sla_sisa_detik < 0;
        }

        return $this->sla_batas_at !== null
            && ($this->ditutup_pada ? $this->ditutup_pada->gt($this->sla_batas_at) : $this->sla_batas_at->isPast());
    }

    /** Token tautan pantau bersifat rahasia, tidak ikut keluar lewat JSON. */
    protected $hidden = ['token_pantau', 'capture_path'];

    /**
     * Lima tahap untuk linimasa. Waktu tiap tahap diambil dari tiket_status_log bila sudah ada.
     *
     * @return list<array{label: string, selesai: bool, sekarang: bool, waktu: mixed}>
     */
    public function langkah(): array
    {
        $posisi = match ($this->status) {
            StatusTiket::Terkirim => 1,
            // Tiket yang dikembalikan validator kembali ke tahap penanganan.
            StatusTiket::DalamPenanganan, StatusTiket::KonfirmasiLapangan, StatusTiket::Dikembalikan => 2,
            StatusTiket::MenungguValidasi => 3,
            StatusTiket::Tertangani => 4,
            default => 0,
        };

        $tahap = [
            // Tiket tanpa isu berasal dari aduan kanal resmi, bukan alarm pemantauan.
            ['label' => $this->isu_id ? 'Alarm' : 'Aduan', 'ke' => []],
            ['label' => 'Terkirim', 'ke' => [StatusTiket::Terkirim]],
            ['label' => 'Penanganan', 'ke' => [StatusTiket::DalamPenanganan, StatusTiket::KonfirmasiLapangan]],
            ['label' => 'Validasi', 'ke' => [StatusTiket::MenungguValidasi, StatusTiket::Dikembalikan]],
            ['label' => 'Tertangani', 'ke' => [StatusTiket::Tertangani]],
        ];

        return collect($tahap)->map(function (array $item, int $indeks) use ($posisi) {
            $waktu = $indeks === 0
                ? ($this->isu?->dihitung_pada ?? $this->created_at)
                : $this->statusLog->first(fn ($log) => in_array($log->ke, $item['ke'], true))?->waktu;

            return [
                'label' => $item['label'],
                'selesai' => $indeks === 0 || $indeks < $posisi || $posisi === 4,
                'sekarang' => $indeks > 0 && $indeks === $posisi && $posisi < 4,
                'waktu' => $waktu,
            ];
        })->all();
    }

    protected function casts(): array
    {
        return [
            'status' => StatusTiket::class,
            'sla_batas_at' => 'datetime',
            'sla_sisa_detik' => 'integer',
            'sla_peringatan_pada' => 'datetime',
            'kolaborasi_media' => 'boolean',
            'ditutup_pada' => 'datetime',
            'dialihkan_pada' => 'datetime',
            'minta_alih_pada' => 'datetime',
            'saran_disposisi' => 'array',
            'saran_disposisi_pada' => 'datetime',
            'poin_respons' => 'integer',
            'poin_penyelesaian' => 'integer',
        ];
    }

    /**
     * Tiket tidak pernah dihapus (PRD bagian 6 aturan 1).
     */
    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw new \LogicException('Tiket tidak boleh dihapus.');
        });
    }

    /**
     * Tambah kolom gambar_sumber: gambar postingan sumber dengan tayangan terbanyak, untuk pengganti
     * ikon kategori bila tiket tidak punya capture. Subquery supaya daftar tidak membuat satu query per baris.
     * platform_sumber: platform postingan bertayangan terbanyak, untuk logo bila tidak ada gambar (kebanyakan postingan tanpa gambar).
     */
    public function scopeDenganGambarSumber(Builder $query): void
    {
        $query->addSelect(['platform_sumber' => SumberKonten::query()->select('sumber_konten.platform')
            ->join('mention', 'mention.sumber_konten_id', '=', 'sumber_konten.id')
            ->whereColumn('mention.isu_id', 'tiket.isu_id')
            ->orderByDesc('sumber_konten.impresi')
            ->limit(1)]);
        $query->addSelect(['gambar_sumber' => SumberKonten::query()->select('sumber_konten.gambar_url')
            ->join('mention', 'mention.sumber_konten_id', '=', 'sumber_konten.id')
            ->whereColumn('mention.isu_id', 'tiket.isu_id')
            ->whereNotNull('sumber_konten.gambar_url')
            ->orderByDesc('sumber_konten.impresi')
            ->limit(1)]);
    }

    /** URL gambar untuk kartu tiket: capture yang diunggah, lalu gambar postingan sumber. */
    public function gambarKartu(): ?string
    {
        return $this->capture_path ? '/tiket/'.$this->id.'/capture' : ($this->gambar_sumber ?? null);
    }

    public function satuanTujuan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class, 'satuan_tujuan_id');
    }

    /** Polda usulan saat satuan tujuan menyatakan tiket bukan wilayahnya. */
    public function mintaAlihUsul(): BelongsTo
    {
        return $this->belongsTo(Satuan::class, 'minta_alih_usul_id');
    }

    public function mintaAlihOleh(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'minta_alih_oleh');
    }

    public function induk(): BelongsTo
    {
        return $this->belongsTo(self::class, 'tiket_induk_id');
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'pic_pengguna_id');
    }

    /** Level isu sekarang bila berbeda dari tingkat tiket (tingkat tiket tidak ikut berubah setelah dikirim). */
    public function alertKini(): ?string
    {
        $level = $this->isu?->level;

        return $level && $level->value !== strtolower((string) $this->tingkat_urgensi) ? 'Sentimen kini: '.$level->label() : null;
    }

    public function isu(): BelongsTo
    {
        return $this->belongsTo(Isu::class);
    }

    /** Batas "kerja baru": pengembalian terakhir atau pembukaan kembali tiket yang sudah tertangani. */
    public function batasUlang(): ?string
    {
        return $this->statusLog()->where(fn ($q) => $q->where('ke', StatusTiket::Dikembalikan->value)->orWhere('dari', StatusTiket::Tertangani->value))
            ->reorder()->orderByDesc('id')->toBase()->value('waktu');
    }

    /** Penerima ini sudah menyelesaikan pekerjaannya: ada bukti penyelesaian lengkap, dan setelah batas ulang ada yang baru atau ia mengirim ulang. */
    public function penyelesaianMenunggu(TiketDisposisi $disposisi): bool
    {
        $sejak = $this->batasUlang();
        $lengkap = $disposisi->bukti()->penyelesaianLengkap();
        // Link ke satuan tujuan itu sendiri (bukan bagian/satuan lain) dipenuhi bukti yang diunggah akun dari web.
        $sendiri = $disposisi->satuan_id === $this->satuan_tujuan_id && $disposisi->bagian === null
            ? $this->bukti()->whereNull('disposisi_id')->penyelesaianLengkap() : null;

        return ((clone $lengkap)->exists() || $sendiri?->exists()) && (! $sejak
            || (clone $lengkap)->where('waktu', '>', $sejak)->exists()
            || $sendiri?->where('waktu', '>', $sejak)->exists()
            || ($disposisi->dikirim_ulang_pada !== null && $disposisi->dikirim_ulang_pada->gt($sejak)));
    }

    public function statusLog(): HasMany
    {
        return $this->hasMany(TiketStatusLog::class)->orderBy('id');
    }

    public function komentar(): HasMany
    {
        return $this->hasMany(TiketKomentar::class)->orderBy('id');
    }

    public function bukti(): HasMany
    {
        return $this->hasMany(TiketBukti::class)->orderBy('id');
    }

    public function hasilCek(): HasMany
    {
        return $this->hasMany(HasilCek::class)->orderBy('id');
    }

    /** Hasil cek yang berlaku: baris terbaru. Klarifikasi hoaks hanya mengikuti baris ini. */
    public function hasilCekTerakhir(): HasOne
    {
        return $this->hasOne(HasilCek::class)->latestOfMany('id');
    }

    public function disposisi(): HasMany
    {
        return $this->hasMany(TiketDisposisi::class)->orderBy('id');
    }

    /** Penerima link yang wajib mengirim penyelesaian: aktif dan tidak meneruskan ke penerima lain. */
    public function penerimaWajib(): HasMany
    {
        // Link kedaluwarsa tidak lagi bisa mengirim bukti, jadi tidak boleh menahan validasi.
        $berlaku = fn ($q) => $q->whereNull('dicabut_pada')->where('kedaluwarsa_pada', '>', now());

        // Bukti instansi luar tidak diwajibkan, supaya tiket tidak menunggu pihak di luar kepolisian.
        return $this->disposisi()->where($berlaku)->whereDoesntHave('anak', $berlaku)
            ->whereDoesntHave('satuan', fn ($q) => $q->where('jenis', Satuan::INSTANSI));
    }

    public function perintah(): HasMany
    {
        return $this->hasMany(TiketPerintah::class)->orderByDesc('id');
    }
}
