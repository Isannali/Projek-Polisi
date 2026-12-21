<?php

namespace App\Services\Ingesti;

use App\Models\KataKunci;
use App\Models\Pengaturan;
use App\Models\Pengguna;
use App\Services\Audit\AuditLogger;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Jadwal kata kunci bergilir (15 Des 2026). Tiap jam tetap 12 kata, jadi pengeluaran pengambilan tidak berubah:
 * inti (paling banyak 3, tiap jam) + tema jam itu (paling banyak 6) + sisanya bergiliran dari kata yang paling lama
 * tidak dipilih. Selama jadwal kosong, putaran rutin memakai kata kunci aktif seperti sebelumnya. Tema yang sedang melonjak
 * di berita (LonjakanTema) didahulukan di slot giliran.
 */
class JadwalTema
{
    public const KUNCI = 'jadwal_tema';

    public const TOTAL = 12;

    public const INTI_MAKS = 3;

    public const TEMA_MAKS = 6;

    /** Riwayat giliran (id kata => waktu terakhir dipilih) di tabel pengaturan (QC 15 Des): urutan giliran tidak mulai dari awal saat cache dihapus. */
    private const KUNCI_DIPILIH = 'tema_dipilih';

    /** Kunci cache lama, dibaca sekali sebagai awal saat rilis. */
    private const KUNCI_DIPILIH_LAMA = 'ews.ingest.tema.dipilih';

    private const KELOMPOK_LUAR = ['Sistem', 'khusus'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<int, string> jam WIB (0–23) => nama tema */
    public function jadwal(): array
    {
        $nilai = (array) (Pengaturan::find(self::KUNCI)?->nilai ?? []);
        $hasil = [];
        foreach ($nilai as $jam => $tema) {
            if (is_numeric($jam) && (int) $jam >= 0 && (int) $jam <= 23 && is_string($tema) && trim($tema) !== '') {
                $hasil[(int) $jam] = trim($tema);
            }
        }
        ksort($hasil);

        return $hasil;
    }

    /**
     * Kata untuk siklus terjadwal pada jam WIB ini, atau null bila jadwal belum diisi (pakai kata kunci aktif).
     *
     * @return Collection<int, KataKunci>|null
     */
    public function kataJam(int $jam): ?Collection
    {
        $jadwal = $this->jadwal();
        if ($jadwal === []) {
            return null;
        }
        $kumpulan = KataKunci::query()->whereNotIn('kelompok', self::KELOMPOK_LUAR)
            ->where(fn ($q) => $q->where('aktif', true)->orWhere('inti', true)->orWhereNotNull('tema'))
            ->orderBy('id')->get();
        $riwayat = (array) (Pengaturan::find(self::KUNCI_DIPILIH)?->nilai ?? Cache::get(self::KUNCI_DIPILIH_LAMA, []));
        $naik = Cache::get(LonjakanTema::KUNCI_NAIK);
        // Hasil 7 hari hanya dipakai untuk mengurutkan kata tema yang naik kelas, jadi dihitung hanya bila ada.
        $hasil = $naik === null ? [] : array_map(fn (array $h) => $h['postingan'], app(KesehatanKataKunci::class)->semua(\Carbon\CarbonImmutable::now()));
        $dipilih = self::pilih($kumpulan, $jadwal, $jam, $riwayat, $naik, $hasil);
        foreach ($dipilih as $kata) {
            $riwayat[$kata->id] = now()->getTimestamp();
        }
        // Kata yang sudah dihapus tidak disimpan terus.
        Pengaturan::updateOrCreate(['kunci' => self::KUNCI_DIPILIH], ['nilai' => array_intersect_key($riwayat, $kumpulan->keyBy('id')->all())]);

        return $dipilih;
    }

    /**
     * Pilihan murni (tanpa basis data) supaya bisa diuji untuk 24 jam.
     *
     * @param  Collection<int, KataKunci>  $kumpulan
     * @param  array<int, string>  $jadwal
     * @param  array<int, int>  $riwayat  id kata => waktu terakhir dipilih
     * @param  ?string  $naik  tema yang naik kelas: katanya didahulukan di slot giliran
     * @param  array<int, int>  $hasil  id kata => jumlah postingan 7 hari
     * @return Collection<int, KataKunci>
     */
    public static function pilih(Collection $kumpulan, array $jadwal, int $jam, array $riwayat, ?string $naik = null, array $hasil = []): Collection
    {
        $lama = fn (KataKunci $k) => [(int) ($riwayat[$k->id] ?? 0), $k->id];
        $inti = $kumpulan->filter(fn (KataKunci $k) => $k->inti)->sortBy('id')->take(self::INTI_MAKS);
        $temaJam = mb_strtolower($jadwal[$jam] ?? '');
        $tema = $temaJam === '' ? collect() : $kumpulan
            ->filter(fn (KataKunci $k) => ! $k->inti && mb_strtolower((string) $k->tema) === $temaJam)
            ->sortBy($lama)->take(self::TEMA_MAKS);
        $terpilih = $inti->concat($tema);
        $naikKata = fn (KataKunci $k) => $naik !== null && mb_strtolower((string) $k->tema) === mb_strtolower($naik);
        // Kata tema yang naik kelas didahulukan menurut hasil 7 hari terbanyak (QC 15 Des 2026): slot gilirannya sedikit,
        // jadi kata yang paling produktif dicari dulu. Kata lain tetap bergiliran dari yang paling lama.
        $giliran = $kumpulan->reject(fn (KataKunci $k) => $terpilih->contains('id', $k->id))
            ->sortBy(fn (KataKunci $k) => [$naikKata($k) ? 0 : 1, $naikKata($k) ? -($hasil[$k->id] ?? 0) : 0, ...$lama($k)])
            ->take(self::TOTAL - $terpilih->count());

        return $terpilih->concat($giliran)->values();
    }

    /** Isi formulir menu Kata kunci. @return array{inti: string, tema: string, varian: string, wajib: string, jadwal: array<int, string>, nama: list<string>, naik: ?string} */
    public function untukForm(): array
    {
        $kata = KataKunci::query()->whereNotIn('kelompok', self::KELOMPOK_LUAR)->orderBy('kata')->get();

        return [
            'inti' => $kata->where('inti', true)->pluck('kata')->implode("\n"),
            'tema' => $kata->whereNotNull('tema')->where('inti', false)->groupBy('tema')
                ->map(fn (Collection $isi, string $tema) => $tema.': '.$isi->pluck('kata')->implode(', '))->implode("\n"),
            'varian' => $kata->filter(fn (KataKunci $k) => ! empty($k->varian))
                ->map(fn (KataKunci $k) => $k->kata.': '.implode(', ', $k->varian))->implode("\n"),
            'wajib' => $kata->where('wajib_polisi', true)->pluck('kata')->implode(', '),
            'jadwal' => $this->jadwal(),
            'nama' => $kata->whereNotNull('tema')->pluck('tema')->unique()->sort()->values()->all(),
            'naik' => Cache::get(LonjakanTema::KUNCI_NAIK),
        ];
    }

    /** Kata inti dan kata tiap tema, untuk daftar hasil di menu. @return Collection<string, Collection<int, KataKunci>> */
    public function daftarPerTema(): Collection
    {
        $kata = KataKunci::query()->whereNotIn('kelompok', self::KELOMPOK_LUAR)
            ->where(fn ($q) => $q->where('inti', true)->orWhereNotNull('tema'))->orderBy('kata')->get();

        return collect(['Inti (tiap jam)' => $kata->where('inti', true)->values()])
            ->merge($kata->where('inti', false)->groupBy('tema')->sortKeys())->filter(fn (Collection $isi) => $isi->isNotEmpty());
    }

    /**
     * Simpan dari formulir. Teks bebas: inti satu kata per baris; tema dan varian "nama: kata, kata"; kata wajib polisi
     * dipisah koma atau baris. Kata baru disimpan nonaktif, jadi batas 12 kata kunci aktif tetap berlaku.
     *
     * @param  array<int|string, string|null>  $jadwal
     */
    public function simpan(string $inti, string $tema, string $varian, array $jadwal, Pengguna $admin, string $wajib = '', ?string $kategoriBaru = null): void
    {
        $daftarWajib = array_values(array_unique(array_filter(array_map(fn ($b) => $this->kata($b), preg_split('/[\r\n,]+/', $wajib) ?: []))));
        $daftarInti = array_values(array_unique(array_filter(array_map(fn ($b) => $this->kata($b), preg_split('/[\r\n,]+/', $inti) ?: []))));
        if (count($daftarInti) > self::INTI_MAKS) {
            throw new DomainException('Kata inti paling banyak '.self::INTI_MAKS.'.');
        }
        $daftarTema = $this->baris($tema);
        $daftarVarian = $this->baris($varian);
        $namaTema = [];
        foreach (array_keys($daftarTema) as $nama) {
            $namaTema[mb_strtolower($nama)] = $nama;
        }
        $jadwalBersih = [];
        foreach ($jadwal as $jam => $nama) {
            $nama = trim((string) $nama);
            if ($nama === '' || ! is_numeric($jam) || (int) $jam < 0 || (int) $jam > 23) {
                continue;
            }
            if (! isset($namaTema[mb_strtolower($nama)])) {
                throw new DomainException("Tema \"{$nama}\" di jam ".sprintf('%02d.00', $jam).' belum ada di daftar tema.');
            }
            $jadwalBersih[(int) $jam] = $namaTema[mb_strtolower($nama)];
        }
        ksort($jadwalBersih);

        // Kata baru wajib berkategori (QC 15 Des 2026): kata tema ikut kategori temanya bila tema itu sudah punya, selain itu
        // memakai Kategori kata baru di formulir.
        $kategoriBaru = array_key_exists((string) $kategoriBaru, config('kategori.topik', [])) ? $kategoriBaru : null;
        $terdaftar = KataKunci::query()->whereNotIn('kelompok', self::KELOMPOK_LUAR)->pluck('kata')->flip();
        $kategoriTema = KataKunci::query()->whereNotIn('kelompok', self::KELOMPOK_LUAR)->whereNotNull('tema')->where('topik', '!=', 'umum')
            ->get(['tema', 'topik'])->groupBy(fn (KataKunci $k) => mb_strtolower($k->tema))
            ->map(fn (Collection $isi) => $isi->countBy('topik')->sortDesc()->keys()->first());
        $topikKata = [];
        foreach ($daftarTema as $nama => $isi) {
            foreach ($isi as $kata) {
                $topikKata[$kata] ??= $kategoriTema[mb_strtolower($nama)] ?? $kategoriBaru;
            }
        }
        foreach ([...$daftarInti, ...array_map(fn ($k) => $this->kata($k), array_keys($daftarVarian)), ...$daftarWajib] as $kata) {
            $topikKata[$kata] ??= $kategoriBaru;
        }
        $tanpaKategori = array_keys(array_filter($topikKata, fn ($topik, $kata) => $topik === null && ! $terdaftar->has($kata), ARRAY_FILTER_USE_BOTH));
        if ($tanpaKategori !== []) {
            throw new DomainException('Kata baru "'.implode(', ', array_slice($tanpaKategori, 0, 5)).'" belum punya kategori. Pilih Kategori kata baru.');
        }

        DB::transaction(function () use ($daftarInti, $daftarTema, $daftarVarian, $daftarWajib, $jadwalBersih, $admin, $topikKata): void {
            $sebelum = $this->untukForm();
            KataKunci::query()->whereNotIn('kelompok', self::KELOMPOK_LUAR)->update(['tema' => null, 'inti' => false, 'varian' => null, 'wajib_polisi' => false]);
            foreach ($daftarInti as $kata) {
                $this->cariAtauBuat($kata, $admin, $topikKata[$kata])->forceFill(['inti' => true])->saveQuietly();
            }
            foreach ($daftarTema as $nama => $isi) {
                foreach ($isi as $kata) {
                    $model = $this->cariAtauBuat($kata, $admin, $topikKata[$kata]);
                    if (! $model->inti) {
                        $model->forceFill(['tema' => mb_substr($nama, 0, 80)])->saveQuietly();
                    }
                }
            }
            foreach ($daftarVarian as $kata => $isi) {
                $utama = $this->kata($kata);
                $this->cariAtauBuat($utama, $admin, $topikKata[$utama])->forceFill(['varian' => array_values(array_diff($isi, [$utama]))])->saveQuietly();
            }
            foreach ($daftarWajib as $kata) {
                $this->cariAtauBuat($kata, $admin, $topikKata[$kata])->forceFill(['wajib_polisi' => true])->saveQuietly();
            }
            Pengaturan::updateOrCreate(['kunci' => self::KUNCI], ['nilai' => $jadwalBersih, 'diubah_oleh' => $admin->id]);
            $this->audit->catat($admin, 'kata_kunci.jadwal_tema.ubah', 'pengaturan', null, $sebelum, $this->untukForm());
        });
    }

    private function cariAtauBuat(string $kata, Pengguna $admin, ?string $topik): KataKunci
    {
        return KataKunci::query()->whereNotIn('kelompok', self::KELOMPOK_LUAR)->where('kata', $kata)->orderByDesc('aktif')->first()
            ?? KataKunci::create(['kelompok' => 'utama', 'kata' => $kata, 'topik' => $topik, 'aktif' => false, 'versi' => 1, 'diubah_oleh' => $admin->id, 'diubah_pada' => now()]);
    }

    /** @return array<string, list<string>> "nama: a, b" per baris */
    private function baris(string $teks): array
    {
        $hasil = [];
        foreach (preg_split('/\r\n|\r|\n/', $teks) ?: [] as $nomor => $baris) {
            if (trim($baris) === '') {
                continue;
            }
            if (! str_contains($baris, ':')) {
                throw new DomainException('Baris '.($nomor + 1).' perlu tanda titik dua, contoh "Perlindungan anak: bully, perundungan".');
            }
            [$nama, $isi] = explode(':', $baris, 2);
            $nama = Str::squish($nama);
            $kata = array_values(array_unique(array_filter(array_map(fn ($k) => $this->kata($k), explode(',', $isi)))));
            if ($nama === '' || $kata === []) {
                throw new DomainException('Baris '.($nomor + 1).' perlu nama dan paling sedikit satu kata.');
            }
            $hasil[$nama] = array_values(array_unique([...($hasil[$nama] ?? []), ...$kata]));
        }

        return $hasil;
    }

    private function kata(string $kata): string
    {
        $kata = Str::lower(Str::squish($kata));
        if ($kata !== '' && (mb_strlen($kata) < 2 || mb_strlen($kata) > 120)) {
            throw new DomainException("Kata \"{$kata}\" harus 2 sampai 120 huruf.");
        }

        return $kata;
    }
}
