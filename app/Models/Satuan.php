<?php

namespace App\Models;

use App\Enums\LevelIsu;
use App\Enums\StatusTiket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Satuan wilayah (Mabes, Polda, Polres, Polresta, Polrestabes, Polsek).
 * `path` = id leluhur dan diri sendiri, berbentuk "/1/5/12/".
 */
class Satuan extends Model
{
    protected $table = 'satuan';

    /** Koordinat perkiraan per kode satuan untuk penanda peta. Perlu verifikasi Mabes. */
    public const KOORDINAT = [
        'MABES' => [-6.2436, 106.8166],
        'JATIM' => [-7.3166, 112.7293],
        'SURABAYA' => [-7.2620, 112.7385],
        'SURABAYA-TEGALSARI' => [-7.2615, 112.7390],
        'ACEH' => [5.5483, 95.3238],
        'SUMUT' => [3.5952, 98.6722],
        'SUMBAR' => [-0.9471, 100.4172],
        'RIAU' => [0.5071, 101.4478],
        'KEPRI' => [1.0456, 104.0305],
        'JAMBI' => [-1.6101, 103.6131],
        'SUMSEL' => [-2.9761, 104.7754],
        'BABEL' => [-2.1316, 106.1169],
        'BENGKULU' => [-3.7928, 102.2608],
        'LAMPUNG' => [-5.3971, 105.2668],
        'BANTEN' => [-6.12, 106.1503],
        'METRO-JAYA' => [-6.225, 106.809],
        'JABAR' => [-6.9175, 107.6191],
        'JATENG' => [-6.9667, 110.4167],
        'DIY' => [-7.7956, 110.3695],
        'BALI' => [-8.6705, 115.2126],
        'NTB' => [-8.5833, 116.1167],
        'NTT' => [-10.1772, 123.607],
        'KALBAR' => [-0.0263, 109.3425],
        'KALTENG' => [-2.2088, 113.9213],
        'KALSEL' => [-3.3186, 114.5944],
        'KALTIM' => [-1.2379, 116.8529],
        'KALTARA' => [2.8375, 117.3653],
        'SULUT' => [1.4748, 124.8421],
        'GORONTALO' => [0.5435, 123.0568],
        'SULTENG' => [-0.9003, 119.8779],
        'SULBAR' => [-2.6748, 118.8885],
        'SULSEL' => [-5.1477, 119.4327],
        'SULTRA' => [-3.9985, 122.5127],
        'MALUKU' => [-3.6954, 128.1814],
        'MALUT' => [0.7893, 127.3842],
        'PAPUA' => [-2.5337, 140.7181],
        'PAPUA-BARAT' => [-0.8615, 134.062],
        'PAPUA-TENGAH' => [-3.3667, 135.4833],
        'PAPUA-BARAT-DAYA' => [-0.8762, 131.2558],
    ];

    /**
     * Kotak wilayah hukum tiap Polda untuk bingkai peta: [[selatan, barat], [utara, timur]].
     * Perkiraan daratan dan pulau berpenghuni, dibulatkan keluar; bukan garis batas resmi.
     * Pulau kecil yang jauh dari daratan utama dan bukan kabupaten sendiri (Karimunjawa, Bawean, Masalembu, Kangean, Enggano,
     * Sabira, Takabonerate, Laut Kecil) di luar kotak supaya wilayah utama memenuhi layar; pulau itu tetap terjangkau dengan menggeser peta.
     */
    public const BINGKAI = [
        'ACEH' => [[1.9, 94.9], [6.2, 98.4]],
        'SUMUT' => [[-0.8, 96.9], [4.4, 100.6]],
        'SUMBAR' => [[-3.5, 98.5], [1.0, 101.95]],
        'RIAU' => [[-1.2, 99.95], [2.95, 103.9]],
        'KEPRI' => [[-1.1, 103.2], [4.9, 109.3]],
        'JAMBI' => [[-2.8, 101.1], [-0.65, 104.6]],
        'SUMSEL' => [[-4.95, 102.0], [-1.5, 106.3]],
        'BABEL' => [[-3.4, 105.05], [-1.45, 108.5]],
        'BENGKULU' => [[-5.05, 100.95], [-2.25, 103.8]],
        'LAMPUNG' => [[-6.15, 103.55], [-3.7, 106.0]],
        'BANTEN' => [[-7.1, 105.05], [-5.8, 106.8]],
        // Jakarta, Depok, Bekasi, Tangerang kota, dan Kepulauan Seribu.
        'METRO-JAYA' => [[-6.5, 106.5], [-5.55, 107.3]],
        'JABAR' => [[-7.85, 106.35], [-5.9, 108.9]],
        'JATENG' => [[-8.25, 108.55], [-6.35, 111.8]],
        'DIY' => [[-8.25, 109.95], [-7.5, 110.9]],
        'JATIM' => [[-8.85, 110.85], [-6.7, 114.7]],
        'BALI' => [[-8.9, 114.4], [-8.0, 115.75]],
        'NTB' => [[-9.15, 115.8], [-8.0, 119.4]],
        'NTT' => [[-11.05, 118.85], [-7.95, 125.25]],
        'KALBAR' => [[-3.1, 108.6], [2.15, 114.25]],
        'KALTENG' => [[-3.6, 110.7], [0.85, 115.9]],
        'KALSEL' => [[-4.3, 114.3], [-1.3, 116.6]],
        'KALTIM' => [[-2.45, 113.8], [2.6, 119.05]],
        'KALTARA' => [[1.1, 114.55], [4.45, 118.0]],
        'SULUT' => [[0.25, 123.05], [5.6, 127.2]],
        'GORONTALO' => [[0.25, 121.15], [1.1, 123.6]],
        'SULTENG' => [[-3.7, 119.35], [1.4, 124.2]],
        'SULBAR' => [[-3.6, 118.7], [-0.8, 119.9]],
        'SULSEL' => [[-6.6, 119.2], [-1.85, 121.9]],
        'SULTRA' => [[-6.25, 120.85], [-2.75, 124.65]],
        'MALUKU' => [[-8.45, 125.65], [-2.7, 134.95]],
        'MALUT' => [[-2.55, 124.25], [2.7, 129.7]],
        // Masih mencakup Papua Selatan dan Papua Pegunungan (Merauke, Jayawijaya).
        'PAPUA' => [[-9.2, 134.75], [-0.4, 141.05]],
        'PAPUA-BARAT' => [[-4.5, 131.8], [-0.3, 135.3]],
        'PAPUA-TENGAH' => [[-5.2, 134.5], [-2.2, 138.4]],
        'PAPUA-BARAT-DAYA' => [[-2.4, 129.25], [0.65, 133.5]],
    ];

    /**
     * Bingkai peta bila cakupan memuat tepat satu Polda; selain itu null dan peta mengikuti titik datanya.
     *
     * @param  iterable<string>  $kodePolda
     * @return array{0: array{0: float, 1: float}, 1: array{0: float, 1: float}}|null
     */
    public static function bingkaiPeta(iterable $kodePolda): ?array
    {
        $kode = collect($kodePolda)->values();

        return $kode->count() === 1 ? (self::BINGKAI[$kode[0]] ?? null) : null;
    }

    protected $fillable = ['jenis', 'nama', 'kode', 'parent_id', 'path', 'aktif', 'lintang', 'bujur', 'alamat', 'telepon'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean', 'lintang' => 'float', 'bujur' => 'float'];
    }

    /** Nomor untuk tautan wa.me: hanya angka, awalan 0 diganti 62. */
    public function nomorWa(): ?string
    {
        return self::keNomorWa($this->telepon);
    }

    public static function keNomorWa(?string $telepon): ?string
    {
        $angka = preg_replace('/\D/', '', (string) $telepon);

        return $angka === '' ? null : (str_starts_with($angka, '0') ? '62'.substr($angka, 1) : $angka);
    }

    /** @return array<string, mixed> isi database/data/master_satuan.php (referensi alamat dan telepon kantor). */
    private static function dataMaster(): array
    {
        static $data = null;

        return $data ??= (is_file($f = database_path('data/master_satuan.php')) ? require $f : []);
    }

    /** @return list<string> nama satuan yang alamatnya bertentangan antar sumber. */
    public static function namaPerluCek(): array
    {
        return self::dataMaster()['perlu_cek'] ?? [];
    }

    /** Telepon kantor referensi (bukan nomor WA); tidak pernah diisi otomatis. */
    public function teleponKantorReferensi(): ?string
    {
        $d = self::dataMaster();

        return $d['polda'][$this->kode]['telepon_kantor'] ?? $d['polres_jatim'][$this->nama]['telepon_kantor'] ?? null;
    }

    public function alamatPerluDicek(): bool
    {
        return blank($this->alamat) || in_array($this->nama, self::namaPerluCek(), true);
    }

    /** Instansi luar (Dishub, Dinas PPA, dsb.): penerima link penanganan, bukan satuan kepolisian. */
    public const INSTANSI = 'instansi';

    public static function labelJenis(string $jenis): string
    {
        return $jenis === self::INSTANSI ? 'Instansi luar' : ucfirst($jenis);
    }

    /** Hanya Polda dan Polres yang diminta punya nomor WA piket. */
    public function scopeTanpaWaPiket(Builder $query): Builder
    {
        return $query->whereIn('jenis', ['polda', 'polres', 'polresta', 'polrestabes'])
            ->where(fn ($q) => $q->whereNull('telepon')->orWhere('telepon', ''));
    }

    public function scopeAlamatPerluDicek(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('alamat')->orWhere('alamat', '')->orWhereIn('nama', self::namaPerluCek()));
    }

    public function kontak(): HasMany
    {
        return $this->hasMany(KontakSatuan::class)->orderByDesc('utama')->orderBy('id');
    }

    protected static function booted(): void
    {
        // Nama dan induk satuan ikut dalam daftar akun resmi yang di-cache.
        static::saved(fn () => \App\Services\Ingesti\AkunResmi::lupakan());
        static::deleted(fn () => \App\Services\Ingesti\AkunResmi::lupakan());
    }

    public function akunMedsos(): HasMany
    {
        return $this->hasMany(AkunMedsosSatuan::class)->orderBy('id');
    }

    public function induk(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function anak(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Satuan ini dan seluruh turunannya.
     */
    public function scopeDenganTurunan(Builder $query, self $satuan): Builder
    {
        return $query->where('path', 'like', $satuan->path.'%');
    }

    /**
     * Isu Tinggi/Kritis, tiket aktif, dan tiket aktif terlambat penanganan per satuan, termasuk seluruh turunannya.
     * Tiga kueri untuk semua satuan (bukan tiga per satuan); angka tiap satuan dijumlahkan ke semua leluhur di path.
     *
     * @param  list<int>  $ids
     * @return array<int, array{isu_prioritas: int, tiket_aktif: int, terlambat: int}>
     */
    public static function angkaBerjenjang(array $ids): array
    {
        $isu = Isu::query()->whereIn('level', [LevelIsu::Tinggi->value, LevelIsu::Kritis->value])->whereNotNull('satuan_wilayah_id')
            ->groupBy('satuan_wilayah_id')->selectRaw('satuan_wilayah_id as id, count(*) as n')->pluck('n', 'id');
        $tiket = Tiket::query()->whereNotIn('status', StatusTiket::nilaiSelesai())->whereNotNull('satuan_tujuan_id')->groupBy('satuan_tujuan_id')
            ->selectRaw('satuan_tujuan_id as id, count(*) as aktif, sum(case when sla_batas_at < ? then 1 else 0 end) as terlambat', [now()])
            ->toBase()->get()->keyBy('id');
        $hasil = array_fill_keys($ids, ['isu_prioritas' => 0, 'tiket_aktif' => 0, 'terlambat' => 0]);

        foreach (static::query()->whereIn('id', $isu->keys()->merge($tiket->keys())->unique())->pluck('path', 'id') as $id => $path) {
            $tambah = ['isu_prioritas' => (int) ($isu[$id] ?? 0), 'tiket_aktif' => (int) ($tiket[$id]->aktif ?? 0), 'terlambat' => (int) ($tiket[$id]->terlambat ?? 0)];
            foreach (array_filter(explode('/', $path)) as $induk) {
                if (isset($hasil[(int) $induk])) {
                    foreach ($tambah as $kunci => $n) {
                        $hasil[(int) $induk][$kunci] += $n;
                    }
                }
            }
        }

        return $hasil;
    }

    /**
     * Logo Polda dari berkas statis public/assets/img/polda/<kode>.png; null bila berkasnya belum ada.
     */
    public static function logoPolda(?string $kode): ?string
    {
        $berkas = 'assets/img/polda/'.Str::slug((string) $kode).'.png';

        return $kode && is_file(public_path($berkas)) ? '/'.$berkas : null;
    }

    /**
     * Logo Polda yang menaungi satuan ini (Polda itu sendiri, Polres, atau Polsek di bawahnya); Mabes tidak punya.
     */
    public function logo(): ?string
    {
        return self::logoPolda($this->jenis === 'polda'
            ? $this->kode
            : self::whereIn('id', array_filter(explode('/', (string) $this->path)))->where('jenis', 'polda')->value('kode'));
    }

    /**
     * Membuat path untuk satuan baru di bawah induk (atau akar bila induk null).
     */
    public static function pathUntuk(?self $induk, int $id): string
    {
        return ($induk?->path ?? '/').$id.'/';
    }
}
