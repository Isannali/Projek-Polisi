<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Kata kunci pemantauan (A5 bagian 4). Setiap perubahan disalin ke KataKunciRiwayat.
 */
class KataKunci extends Model
{
    protected $table = 'kata_kunci';

    protected $fillable = ['kelompok', 'kata', 'topik', 'aktif', 'versi', 'diubah_oleh', 'diubah_pada', 'tema', 'inti', 'varian', 'wajib_polisi'];

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
            'inti' => 'boolean',
            'wajib_polisi' => 'boolean',
            'varian' => 'array',
            'diubah_pada' => 'datetime',
        ];
    }

    /** Kata ini beserta variannya, untuk memetakan data ke kata kunci. @return list<string> */
    public function istilah(): array
    {
        return array_values(array_unique([$this->kata, ...array_filter((array) $this->varian, 'is_string')]));
    }

    /** Istilah polisi untuk kata wajib_polisi; empat pertama ikut kueri, seluruhnya dipakai pemetaan (token utuh). */
    public const ISTILAH_POLISI = ['polisi', 'polri', 'polres', 'polsek', 'polda', 'kepolisian', 'kapolri', 'kapolda', 'kapolres',
        'kapolsek', 'polresta', 'polrestabes', 'polantas', 'brimob', 'propam', 'bhabinkamtibmas', 'reskrim', 'satlantas'];

    /** Kueri berita: kata dan variannya digabung OR dalam satu pencarian (gratis); tanpa varian sama dengan kata itu. */
    public function kueriBerita(): string
    {
        $istilah = $this->istilah();
        $kueri = count($istilah) === 1 ? $this->kata : implode(' OR ', array_map(fn (string $i) => '"'.$i.'"', $istilah));
        if (! $this->wajib_polisi) {
            return $kueri;
        }

        // AND: kata umum hanya bersama istilah polisi (rancangan jadwal rolling, misalnya "anak" bersama polri/polisi/polres).
        return (count($istilah) === 1 ? '"'.$this->kata.'"' : '('.$kueri.')').' ('.implode(' OR ', array_slice(self::ISTILAH_POLISI, 0, 5)).')';
    }

    /**
     * Kueri media sosial berbayar untuk satu run: satu slot per kata kunci, jadi biaya tetap. Platform yang menerima
     * operator OR (ews.sumber.kueri_or) memakai kueri gabungan seperti berita; platform lain mendapat satu dari tiga
     * istilah utama secara bergiliran tiap jam, dan kata wajib_polisi ditambah "polisi".
     */
    public function kueriMedsos(string $platform, int $putaran): string
    {
        if (in_array($platform, (array) config('ews.sumber.kueri_or', []), true)) {
            return $this->kueriBerita();
        }
        $utama = array_slice($this->istilah(), 0, 3);
        $kueri = $utama[$putaran % count($utama)];

        return $this->wajib_polisi ? $kueri.' polisi' : $kueri;
    }

    /**
     * Frasa pemetaan. Pemeta mencocokkan semua kata frasa dengan urutan bebas, jadi kata wajib_polisi dipasangkan dengan
     * tiap istilah polisi: "anak" hanya cocok bila teks juga memuat polisi, polres, kapolsek, dan seterusnya.
     *
     * @return list<string>
     */
    public function istilahPeta(): array
    {
        if (! $this->wajib_polisi) {
            return $this->istilah();
        }

        return array_merge(...array_map(fn (string $i) => array_map(fn (string $p) => $i.' '.$p, self::ISTILAH_POLISI), $this->istilah()));
    }

    /**
     * Frasa Specific yang diketik di Ambil data sekarang: baris nonaktif berkelompok "khusus", tidak ikut putaran rutin dan
     * tidak tampil di daftar Kata kunci. Null bila frasanya bukan 3 sampai 80 huruf.
     */
    public static function frasaKhusus(mixed $kata, int $userId): ?self
    {
        $frasa = is_string($kata) ? \Illuminate\Support\Str::lower(\Illuminate\Support\Str::squish($kata)) : '';
        if (mb_strlen($frasa) < 3 || mb_strlen($frasa) > 80) {
            return null;
        }

        return static::firstOrCreate(['kelompok' => 'khusus', 'kata' => $frasa], ['aktif' => false, 'versi' => 1, 'diubah_oleh' => $userId, 'diubah_pada' => now()]);
    }

    /** Teks kata kunci untuk postingan yang diambil dari tautan yang ditempel (Ambil data sekarang > Tautan). */
    public const TAUTAN = 'tautan postingan';

    /** Baris "khusus" tetap untuk Ambil dari tautan: alert-nya perlu kata kunci, tetapi baris ini tidak ikut putaran rutin. */
    public static function tautan(int $userId): self
    {
        return static::firstOrCreate(['kelompok' => 'khusus', 'kata' => self::TAUTAN], ['aktif' => false, 'versi' => 1, 'diubah_oleh' => $userId, 'diubah_pada' => now()]);
    }

    protected static function booted(): void
    {
        // Satu-satunya penjaga batas: semua jalur tulis (web, API, seeder) lewat model ini.
        static::saving(function (KataKunci $kata): void {
            $maks = (int) config('ews.kata_kunci_maks_aktif');
            if ($kata->aktif && (! $kata->exists || ! $kata->getOriginal('aktif'))
                && static::where('aktif', true)->where('id', '!=', $kata->id ?? 0)->count() >= $maks) {
                throw new \DomainException("Maksimal {$maks} kata kunci aktif. Nonaktifkan atau ganti satu kata dulu.");
            }
        });

        static::saved(function (KataKunci $kata): void {
            KataKunciRiwayat::create([
                'kata_kunci_id' => $kata->id,
                'kelompok' => $kata->kelompok,
                'kata' => $kata->kata,
                'aktif' => $kata->aktif,
                'versi' => $kata->versi,
                'diubah_oleh' => $kata->diubah_oleh,
                'dicatat_pada' => now(),
            ]);
        });
    }
}
