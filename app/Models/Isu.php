<?php

namespace App\Models;

use App\Enums\LevelIsu;
use App\Enums\StatusTiket;
use App\Enums\StatusVerifikasi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Isu extends Model
{
    protected $table = 'isu';

    /** Rincian hitungan skor tidak ikut ke JSON (API aplikasi); tampilan membacanya langsung dari atribut. */
    protected $hidden = ['faktor', 'versi_bobot'];

    /** Nilai awal sebelum baris ada di basis data (sama dengan default migrasi). */
    protected $attributes = [
        'status_verifikasi' => 'menunggu',
    ];

    protected $fillable = [
        'kata_kunci_id', 'satuan_wilayah_id', 'ringkasan', 'skor', 'level', 'faktor', 'versi_bobot', 'dihitung_pada',
        'status_verifikasi', 'catatan_awal', 'rekomendasi_awal', 'alasan_tidak_relevan', 'diverifikasi_oleh', 'diverifikasi_pada',
        'anomali_pada', 'kejadian_id', 'tiket_peringatan_pada', 'asal',
    ];

    /** Diisi selama proses ambil cepat berjalan: level yang naik karena datanya tidak mengirim notifikasi ke siapa pun. */
    public static bool $tanpaNotifikasi = false;

    /** Awalan alasan riwayat level; diisi sementara oleh hitung ulang karena parameter diubah. */
    public static ?string $awalanAlasanLevel = null;

    /** Bukan kolom: diisi pemanggil sebelum save agar perubahan status tercatat beserta alasan dan pelakunya. */
    public ?string $alasanPerubahan = null;

    public ?int $olehPerubahan = null;

    /** Di model supaya semua penulis level (ingest hitungUlang, LevelOtomatis::terapkanKeSemua, KonfigurasiService, pantau viral) ikut membunyikan notifikasi. */
    protected static function booted(): void
    {
        // created dan updated masing-masing sekali per operasi; saved ikut terpanggil lagi bila model
        // yang baru dibuat disimpan ulang di permintaan yang sama, sehingga bisa mengirim dua kali.
        static::created(function (Isu $isu) {
            \App\Services\Keputusan\LacakLevel::catat($isu);
            self::beritahuBilaNaik($isu, null);
        });
        static::updated(function (Isu $isu) {
            if ($isu->wasChanged('status_verifikasi')) {
                $dari = $isu->getOriginal('status_verifikasi');
                $isu->riwayatStatus()->create([
                    'dari' => $dari instanceof StatusVerifikasi ? $dari : ($dari ? StatusVerifikasi::from($dari) : null),
                    'ke' => $isu->status_verifikasi,
                    'alasan' => $isu->alasanPerubahan ? Str::limit($isu->alasanPerubahan, 300, '') : null,
                    'oleh_id' => $isu->olehPerubahan,
                    'dicatat_pada' => now(),
                ]);
            }
            $isu->alasanPerubahan = $isu->olehPerubahan = null;
            if ($isu->wasChanged(['level', 'skor'])) {
                \App\Services\Keputusan\LacakLevel::catat($isu);
            }
            if (! $isu->wasChanged('level') || ($lama = $isu->getOriginal('level')) === null) {
                return;
            }
            $lama = $lama instanceof LevelIsu ? $lama : LevelIsu::from($lama);
            // Hitung ulang massal yang diam (ambang atau rumus diubah) berjalan tanpa event, jadi tidak tercatat di sini.
            // Faktor baru tersimpan di save yang sama; alasan dihitung dari postingan, jadi cocok dengan level baru.
            $alasan = Str::limit(self::$awalanAlasanLevel.$isu->alasanSingkat(), 300, '');
            $isu->riwayatLevel()->create(['dari' => $lama, 'ke' => $isu->level, 'alasan' => $alasan, 'dicatat_pada' => now()]);
            self::beritahuBilaNaik($isu, $lama);
        });
    }

    public function riwayatLevel(): HasMany
    {
        return $this->hasMany(IsuLevelRiwayat::class)->orderBy('id');
    }

    public function riwayatStatus(): HasMany
    {
        return $this->hasMany(IsuStatusRiwayat::class)->orderBy('id');
    }

    /** Level tertinggi yang pernah dicapai bila sekarang sudah di bawahnya; null bila tidak pernah turun. */
    public function turunDari(): ?LevelIsu
    {
        $puncak = $this->riwayatLevel->pluck('dari')->sortByDesc(fn (LevelIsu $l) => $l->urutan())->first();

        return $puncak && $puncak->urutan() > $this->level->urutan() ? $puncak : null;
    }

    private static function beritahuBilaNaik(Isu $isu, ?LevelIsu $dari): void
    {
        $baru = $isu->level;
        if (self::$tanpaNotifikasi || ! $isu->negatif() || ! $baru || $baru->urutan() < LevelIsu::Tinggi->urutan() || ($dari && $baru->urutan() <= $dari->urutan())) {
            return;
        }

        // Alert yang sudah selesai (tidak relevan atau responnya tuntas) tidak perlu lagi memanggil perhatian.
        if ($isu->status_verifikasi === StatusVerifikasi::TidakRelevan
            || Tiket::where('isu_id', $isu->id)->whereIn('status', StatusTiket::nilaiSelesai())->exists()) {
            return;
        }

        try {
            app(\App\Services\Notifikasi\NotifikasiService::class)->beritahuLevelNaik($isu, $dari);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected function casts(): array
    {
        return [
            'skor' => 'float',
            'level' => LevelIsu::class,
            'faktor' => 'array',
            'dihitung_pada' => 'datetime',
            'status_verifikasi' => StatusVerifikasi::class,
            'diverifikasi_pada' => 'datetime',
            'anomali_pada' => 'datetime',
            'tiket_peringatan_pada' => 'datetime',
        ];
    }

    /** Peringatan dini terkirim yang melewati batas membuat tiket (parameter tiket_batas_menit) dan belum bertiket. */
    public function scopeTerlambatTiket($query)
    {
        return $query->negatif()->where('status_verifikasi', StatusVerifikasi::Dikirim->value)->whereDoesntHave('tiket')
            ->where('diverifikasi_pada', '<=', now()->subMinutes((int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('tiket_batas_menit')));
    }

    /**
     * Aturan klien (7 Des 2026): hanya isu bersentimen negatif (menyudutkan Polri) yang punya level dan bisa menjadi
     * respon. Positif dan netral "cukup diketahui". Isu negatif bila minimal satu postingannya negatif.
     */
    public function scopeNegatif($query)
    {
        return $query->whereHas('sumber', fn ($s) => $s->where('sumber_konten.sentimen', 'negatif'));
    }

    public function negatif(): bool
    {
        if (array_key_exists('ada_negatif', $this->attributes)) {
            return (bool) $this->attributes['ada_negatif'];
        }

        foreach (['sumber', 'sumberLevel'] as $relasi) {
            if ($this->relationLoaded($relasi)) {
                return $this->$relasi->contains(fn ($s) => $s->sentimen === 'negatif');
            }
        }

        return $this->sumber()->where('sumber_konten.sentimen', 'negatif')->exists();
    }

    /**
     * Satu sumber kebenaran status sentimen alert: negatif (bisa dilevel dan dijadikan tiket), belum_dinilai (ada postingan
     * yang belum dinilai Autonomus dan tidak ada yang negatif), atau cukup_diketahui (semua sudah dinilai, tidak ada negatif).
     */
    public function statusSentimen(): string
    {
        if ($this->negatif()) {
            return 'negatif';
        }

        foreach (['sumber', 'sumberLevel'] as $relasi) {
            if ($this->relationLoaded($relasi)) {
                return $this->$relasi->contains(fn ($s) => $s->sentimen === null) ? 'belum_dinilai' : 'cukup_diketahui';
            }
        }

        return $this->sumber()->whereNull('sumber_konten.sentimen')->exists() ? 'belum_dinilai' : 'cukup_diketahui';
    }

    /**
     * Postingan yang masih boleh dinilai lewat tombol "Nilai sekarang": belum dinilai, masuk hari ini (WIB), dan belum
     * pernah dicoba lewat tombol. Satu-satunya sumber aturan ini (layanan dan tampilan sama-sama memakainya).
     */
    public function postinganUntukNilaiSekarang(): BelongsToMany
    {
        return $this->sumber()->whereNull('sumber_konten.sentimen')->whereNull('sumber_konten.nilai_sekarang_pada')
            ->whereNotNull('sumber_konten.teks')->where('sumber_konten.created_at', '>=', now('Asia/Jakarta')->startOfDay()->utc());
    }

    /**
     * Alert yang belum negatif tetapi punya ciri penting (perlu ditangani Polri, ramai, atau memuat kata berisiko) dan
     * masih terbuka untuk ditinjau manusia: belum bertiket dan bukan Tidak relevan.
     */
    public function perluDitinjau(): bool
    {
        if ($this->statusSentimen() === 'negatif' || $this->status_verifikasi === StatusVerifikasi::TidakRelevan) {
            return false;
        }
        if ($this->relationLoaded('tiket') ? $this->tiket->isNotEmpty() : $this->tiket()->exists()) {
            return false;
        }

        $ambang = app(\App\Services\Ews\SkorEws::class)->ambangAktif()['sedang'];
        $kata = \App\Services\Ews\LevelOtomatis::kataBerisiko();

        return $this->postinganLevel()->contains(fn ($s) => $s->perlu_polri === true
            || (int) $s->engagement >= $ambang
            || \App\Services\Ews\LevelOtomatis::kataBerisikoDi((string) $s->teks, $kata) !== []);
    }

    public function kejadian(): BelongsTo
    {
        return $this->belongsTo(Kejadian::class);
    }

    public function kataKunci(): BelongsTo
    {
        return $this->belongsTo(KataKunci::class);
    }

    public function satuanWilayah(): BelongsTo
    {
        return $this->belongsTo(Satuan::class, 'satuan_wilayah_id');
    }

    public function sumber(): BelongsToMany
    {
        return $this->belongsToMany(SumberKonten::class, 'mention', 'isu_id', 'sumber_konten_id')
            ->withPivot(['jenis', 'akun_resmi_satuan_id'])
            ->withTimestamps();
    }

    /** Semua postingan isu, untuk menghitung judul dan alasan level saat tampil (eager load dengan kolom seperlunya). */
    public function sumberLevel(): BelongsToMany
    {
        return $this->sumber();
    }

    private function postinganLevel(): \Illuminate\Support\Collection
    {
        return $this->relationLoaded('sumberLevel') ? $this->sumberLevel : $this->sumberLevel()->get();
    }

    /**
     * Kategori isu: topik terbanyak yang ditetapkan mesin autonomus dari isi postingannya, sehingga ikut
     * berubah bila isi percakapan bergeser. Cadangannya topik kata kunci yang memicu isu.
     */
    public function topik(): ?string
    {
        $terbanyak = $this->postinganLevel()->pluck('topik')->filter()->countBy()->sortDesc()->keys()->first();

        return $terbanyak ?? $this->kataKunci?->topik;
    }

    public function labelTopik(string $kosong = 'Tanpa topik'): string
    {
        return \App\Support\Kategori::label($this->topik(), $kosong);
    }

    /** Judul tampil: judul topik dari autonomus bila ada; selain itu isi postingan dengan engagement tertinggi, lalu ringkasan tersimpan. */
    public function judul(): string
    {
        return $this->kejadian?->judul ?: app(\App\Services\Ringkasan\RingkasanIsu::class)->judul($this->postinganLevel(), $this->ringkasan);
    }

    /** Kata kunci pendek topik (mis. "kerusuhan Kendari"): label kejadian, atau empat kata pertama judul tanpa kata sambung. */
    public function labelPendek(): string
    {
        if (filled($this->kejadian?->label)) {
            return $this->kejadian->label;
        }
        $judul = $this->judul();
        $kata = array_filter(preg_split('/\s+/u', trim($judul)), fn ($k) => ! in_array(mb_strtolower($k), self::KATA_SAMBUNG, true));

        return implode(' ', array_slice($kata, 0, 4)) ?: $judul;
    }

    private const ARTI_SKOR = [
        -3 => 'perkara berat: ada korban, kekerasan, kerusuhan, ajakan aksi massa, atau tuduhan pelanggaran berat oleh polisi',
        -2 => 'keluhan serius atau kecaman, tetapi tanpa korban, kekerasan, atau kerusuhan',
        -1 => 'keluhan ringan',
        0 => 'netral, tanpa konotasi positif maupun negatif',
        1 => 'pujian ringan',
        2 => 'pujian jelas',
        3 => 'pujian kuat',
    ];

    private const KATA_SAMBUNG = ['di', 'ke', 'dari', 'yang', 'dan', 'pada', 'untuk', 'dengan', 'saat', 'usai', 'setelah', 'atas', 'soal', 'oleh', 'karena', 'terhadap', 'akibat', 'akan', 'telah', 'sudah', 'ini', 'itu'];

    /** Inti satu kalimat dari autonomus untuk postingan dengan interaksi tertinggi yang punya ringkasan; null bila belum ada. */
    public function inti(): ?string
    {
        return $this->postinganLevel()->sortByDesc('engagement')->first(fn ($s) => filled($s->ringkasan_ai))?->ringkasan_ai;
    }

    /** Baris kedua (jumlah dan platform) selama ringkasan tersimpan bukan isi postingan yang sama dengan judul. */
    public function keteranganJudul(): ?string
    {
        return str_starts_with($this->ringkasan, mb_substr($this->judul(), 0, 60)) ? null : $this->ringkasan;
    }

    /** Level dan alasannya, mis. "Kritis: 141.536 views, 9% negatif". */
    public function alasanLevel(): string
    {
        $sumber = $this->postinganLevel();

        return $this->level->label().': '.($sumber->isEmpty() ? 'belum ada postingan tersimpan' : app(\App\Services\Ews\LevelOtomatis::class)->analisis($sumber)['alasan']);
    }

    /** Satu sebab penentu level dalam bahasa awam, mis. "Memuat kata berisiko: bentrok". Rinciannya ada di tabel skor. */
    public function alasanSingkat(): string
    {
        $sumber = $this->postinganLevel();

        return $sumber->isEmpty() ? 'Belum ada postingan tersimpan' : app(\App\Services\Ews\LevelOtomatis::class)->analisis($sumber)['singkat'];
    }

    /**
     * Semua dasar level: langkah penilaian skor dan aturan, lalu ringkasan penilaian Autonomus dari data yang sudah tersimpan.
     *
     * @return list<string>
     */
    public function dasarLevel(): array
    {
        $sumber = $this->postinganLevel();
        if ($sumber->isEmpty()) {
            return [];
        }
        $analisis = app(\App\Services\Ews\LevelOtomatis::class)->analisis($sumber);
        // Langkah pertama (skor dan batasnya) diganti rincian awam: tiap bahan skor, sumbangan poinnya, lalu batas level.
        $baris = array_merge($this->caraSkor($analisis, $sumber), array_slice($analisis['langkah'], 1));
        // Level tersimpan bisa berasal dari penghitungan sebelumnya; jangan biarkan daftar ini tampak bertentangan dengan badge.
        // Untuk data negatif level hitungan hanya perkiraan dari batas peringkat, jadi tidak dibandingkan.
        if (! $analisis['negatif'] && $this->level && $analisis['level'] !== $this->level) {
            $baris[] = 'Hitungan terbaru menghasilkan '.$analisis['level']->label().', berbeda dari level '.$this->level->label().' yang tersimpan dari penghitungan sebelumnya.';
        }

        return $baris;
    }

    /**
     * Skor Potensi Viral dalam bahasa awam: tiap bahan dengan persen nilai penuh dan sumbangan poinnya, lalu jumlah dan batas level.
     *
     * @param  array{skor: float, faktor: array<string, ?float>, level: LevelIsu}  $analisis
     * @return list<string>
     */
    private function caraSkor(array $analisis, \Illuminate\Support\Collection $sumber): array
    {
        $parameter = app(\App\Services\Konfigurasi\ParameterService::class);
        $faktor = $analisis['faktor'];
        $bobotAsli = \App\Services\Ews\SkorEws::bobot();
        $bobot = \App\Services\Ews\SkorEws::bobotEfektif($faktor);
        $angka = fn (float $n) => preg_replace('/,0$/', '', number_format($n, 1, ',', '.'));
        $bulat = fn (float $n) => number_format($n, 0, ',', '.');
        $persen = fn (float $c) => $bulat($c * 100).'%';
        $nama = ['narasi' => 'isi postingan', 'komentar' => 'komentar negatif', 'share' => 'interaksi', 'tayangan' => 'tayangan'];

        // Baris pertama: jatah poin tiap bahan, dan bila ada bahan tanpa data, cara jatahnya dibagi ulang.
        $jatah = implode(', ', array_map(fn ($k) => $nama[$k].' '.$angka(100 * $bobotAsli[$k]), array_keys($bobotAsli)));
        $kosong = array_keys(array_filter($bobotAsli, fn ($b, $k) => ($faktor[$k] ?? null) === null, ARRAY_FILTER_USE_BOTH));
        $ada = 100 * array_sum(array_diff_key($bobotAsli, array_flip($kosong)));
        $baris = ['Skor dijumlah dari empat bahan dengan jatah poin: '.$jatah.'.'
            .($kosong !== [] && $ada > 0 ? ' Karena '.implode(' dan ', array_map(fn ($k) => $nama[$k], $kosong)).' belum ada datanya, jatah dibagi ulang ke bahan yang ada (jatah ÷ '.$angka($ada).' × 100): '
                .implode(', ', array_map(fn ($k) => $nama[$k].' '.$angka(100 * $bobot[$k]), array_diff(array_keys($bobotAsli), $kosong))).'.' : '')];

        // Angka mentah tiap bahan, sama dengan cara SkorEws::porsiNegatif() menghitungnya.
        $negatif = $sumber->where('sentimen', 'negatif');
        $dinilai = $sumber->whereNotNull('sentimen');
        $rincianNarasi = $dinilai->groupBy(fn ($s) => $s->sentimen === 'negatif' ? (int) max(-3, min(-1, (int) round((float) $s->skor_sentimen))) : 0)->sortKeys()
            ->map(fn ($g, $k) => $g->count().' bernilai '.($k === 0 ? 'bukan negatif (dihitung 0)' : str_replace('-', '−', (string) $k)))->implode(', ');
        $dibaca = (int) $sumber->sum(fn ($s) => (int) $s->komentar_negatif + (int) $s->komentar_positif);
        $komentarTerbaca = (bool) $parameter->nilai('komentar_aktif') && $dibaca > 0;
        $batasInteraksi = (int) app(\App\Services\Ews\SkorEws::class)->ambangAktif()['tinggi'];
        $batasTayangan = (int) $parameter->nilai('tinggi_tayangan');
        $asal = [
            'narasi' => 'dari '.$dinilai->count().' postingan yang dinilai Autonomus, '.$rincianNarasi.'. Nilai −1 dihitung sepertiga, −2 dua pertiga, −3 penuh, jadi rata-ratanya',
            'komentar' => $komentarTerbaca
                ? $bulat((int) $sumber->sum('komentar_negatif')).' komentar negatif dari '.$bulat($dibaca).' komentar yang dibaca'
                : $bulat((int) $negatif->sum('jumlah_komentar')).' dari '.$bulat((int) $sumber->sum('jumlah_komentar')).' komentar ada di postingan negatif',
            'share' => $bulat((int) $negatif->sum('engagement')).' suka, komentar, dan bagikan di postingan negatif dari batas ramai '.$bulat($batasInteraksi),
            'tayangan' => $bulat((int) $negatif->where('impresi_tersedia', true)->sum('impresi')).' tayangan di postingan negatif dari batas ramai '.$bulat($batasTayangan),
        ];

        foreach (array_keys($bobotAsli) as $kode) {
            $porsi = $faktor[$kode] ?? null;
            $judul = ucfirst($nama[$kode]);
            $baris[] = $porsi === null
                ? $judul.': belum ada data, jadi tidak dihitung.'
                : $judul.': '.$asal[$kode].($kode === 'narasi' ? ' ' : ' = ').$persen($porsi).($kode === 'narasi' ? '' : ($porsi >= 1 ? ' (paling banyak 100%)' : '')).'. Lalu '.$persen($porsi).' × jatah '.$angka(100 * $bobot[$kode]).' = '.$angka(100 * $bobot[$kode] * $porsi).' poin.';
        }
        // Level data negatif dari peringkat nasional (8 Desember 2026); yang ditulis adalah level tersimpan, sama dengan badge.
        $baris[] = 'Jumlahnya '.number_format($analisis['skor'], 0, ',', '.').' dari 100 poin. '.($analisis['negatif']
            ? \App\Services\Ews\LevelOtomatis::keteranganPeringkat().' Data ini masuk '.$this->level->label().'.'
            : $analisis['alasan']);

        return $baris;
    }

    /**
     * Mengapa Autonomus menilai postingan alert ini begitu, dan apakah verifikasi 2x terjadi; null bila belum ada postingan bersentimen.
     * Data yang tidak ada dijelaskan, bukan disembunyikan.
     *
     * @return array{ringkasan: ?string, baris: list<string>}|null
     */
    public function penilaianAutonomus(): ?array
    {
        $sumber = $this->postinganLevel();
        $dinilai = $sumber->whereNotNull('sentimen');
        if ($dinilai->isEmpty()) {
            return null;
        }
        $negatif = $dinilai->where('sentimen', 'negatif');
        $acuan = $negatif->isNotEmpty()
            ? $negatif->sortBy([['skor_sentimen', 'asc'], ['engagement', 'desc']])->first()
            : $dinilai->sortBy([['skor_sentimen', 'asc'], ['engagement', 'desc']])->first();
        $skor = fn ($x) => str_replace('-', '−', (string) round((float) $x, 1));
        $bersih = fn ($t) => rtrim(trim((string) $t), '. ');
        // Arti skor diringkas dari aturan skor di KlasifikasiAi::DEFINISI_SKOR, supaya angka punya dasar yang terbaca.
        $nilai = fn (array $n) => ucfirst((string) ($n['sentimen'] ?? '')).' '.$skor($n['skor'] ?? 0)
            .(isset(self::ARTI_SKOR[(int) ($n['skor'] ?? 0)]) ? ' ('.self::ARTI_SKOR[(int) ($n['skor'] ?? 0)].')' : '');

        $baris = [$negatif->count().' dari '.$dinilai->count().' postingan dinilai negatif.'
            .($negatif->isNotEmpty() ? ' Yang paling berat bernilai '.$skor($acuan->skor_sentimen).' (skala −3 paling negatif sampai +3 paling positif).' : '')];

        $penilaian = $acuan->penilaian_ai;
        $awal = $penilaian['awal'] ?? null;
        $ulang = $penilaian['ulang'] ?? null;
        // Satu hasil akhir: tahap kedua bila ada, selain itu tahap pertama, selain itu label yang tersimpan di postingan.
        $final = is_array($ulang) ? $ulang : ($awal ?? ['sentimen' => $acuan->sentimen, 'skor' => $acuan->skor_sentimen]);
        $dasar = (string) ($final['dasar'] ?? '');
        if (is_array($ulang)) {
            // Penilai kedua membuka alasannya dengan sikap terhadap penilaian pertama; di sini itu tidak bermakna.
            $dasar = preg_replace('/^(tidak\s+)?setuju\b[^:]{0,40}:\s*/iu', '', $dasar);
        }
        $dasar = ucfirst($bersih($dasar));
        $baris[] = 'Penilaian final: '.$nilai($final).'. '
            .($dasar !== '' ? $dasar.'.' : 'Dasarnya belum tercatat karena postingan ini dinilai sebelum dasar penilaian mulai dicatat.')
            .(is_array($ulang) ? ' Sudah diperiksa dua tahap oleh Autonomus'.($acuan->cek_ulang_berubah ? '; hasil tahap pertama dikoreksi.' : '.') : '');

        // Tanda perlu ditangani Polri dari Autonomus (KlasifikasiAi::DEFINISI_PERLU_POLRI), syarat Data Potensi Viral.
        $bertanda = $sumber->whereNotNull('perlu_polri');
        if ($bertanda->isNotEmpty()) {
            $ya = $bertanda->where('perlu_polri', true)->count();
            $baris[] = 'Perlu ditangani Polri: '.($ya > 0 ? 'ya' : 'tidak').($sumber->count() > 1 ? ' ('.$ya.' dari '.$bertanda->count().' postingan yang dinilai).' : '.');
        }

        $dicek = $sumber->filter(fn ($s) => $s->cek_ulang);
        if ($dicek->isNotEmpty() && $sumber->count() > 1) {
            $diubah = $dicek->where('cek_ulang_berubah', true)->count();
            $baris[] = 'Di sentimen ini '.$dicek->count().' postingan diperiksa dua tahap'.($diubah > 0 ? ', '.$diubah.' di antaranya dikoreksi pada tahap kedua.' : ', semuanya tetap sama.');
        }

        return ['ringkasan' => $this->inti(), 'baris' => $baris];
    }

    /**
     * Isi chip alasan di kartu: satu sebab penentu saja. Tujuh chip per kartu terlalu ramai dibaca (4 Desember 2026);
     * rincian per faktor ada di tabel skor pada rincian alert.
     *
     * @return list<string>
     */
    public function rincianAlasan(): array
    {
        return [$this->alasanSingkat()];
    }

    /** Postingan dengan interaksi tertinggi yang tautannya bisa dibuka publik; null bila tidak ada. */
    public function beritaUtama(): ?SumberKonten
    {
        return $this->postinganLevel()->sortByDesc('engagement')->first(fn ($s) => $s->tautanPublik() !== null);
    }

    public function mention(): HasMany
    {
        return $this->hasMany(Mention::class);
    }

    public function tiket(): HasMany
    {
        return $this->hasMany(Tiket::class);
    }
}
