<?php

namespace App\Services\Topik;

use App\Models\Isu;
use App\Models\Pengguna;
use App\Models\Satuan;
use App\Models\SumberKonten;
use App\Services\Isu\KejadianService;
use App\Services\Wilayah\CakupanTiket;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Feed topik di Ringkasan, dibangun di atas Kejadian. Satu kartu = satu Kejadian (hanya alert dalam cakupan
 * pengguna); alert tanpa kejadian_id tampil sebagai kartu satu sumber. Semua angka dari KejadianService::ringkasan.
 */
class FeedTopik
{
    /** Pilihan urutan Topik: waktu (permintaan 2 Desember 2026) dan level (8 Desember 2026). */
    public const URUTAN = ['terbaru' => 'Terbaru', 'terlama' => 'Terlama', 'level_turun' => 'Kritis ke rendah', 'level_naik' => 'Rendah ke kritis'];

    /**
     * Batas semua(), yang kini hanya dipakai saat mencari kata (pencarian ejaan mirip butuh teks postingan di memori).
     * Tanpa kata cari, halaman memakai indeks() yang dihitung database dan tidak dibatasi.
     */
    public const MAKS_ISU = 2000;

    /** True bila semua() terpotong di MAKS_ISU; Topik menyebutnya di baris hasil. */
    public bool $terpotong = false;

    public function __construct(private readonly CakupanTiket $cakupan, private readonly KejadianService $kejadian) {}

    /** Nama terbaca dari kode topik, mis. lalu_lintas menjadi "Lalu lintas". */
    public static function labelKategori(?string $kode): string
    {
        return \App\Support\Kategori::label($kode, 'Tanpa kategori');
    }

    /**
     * Semua kartu dalam cakupan pengguna dengan alert yang masuk sistem dalam jendela [dari, sampai) (null = tanpa batas).
     *
     * @param  array{0: ?\DateTimeInterface, 1: ?\DateTimeInterface}|null  $jendela
     * @return Collection<int, array<string, mixed>>
     */
    public function semua(Pengguna $pengguna, ?array $jendela = null, ?string $cari = null): Collection
    {
        $dasar = fn () => $this->cakupan->isu($pengguna)->with(self::RELASI);
        $dalamJendela = $this->dalamJendela($dasar(), $jendela)->latest('id')->limit(self::MAKS_ISU)->get();
        $this->terpotong = $dalamJendela->count() >= self::MAKS_ISU;
        // Saat mencari, alert lama yang judul topiknya atau postingannya memuat semua kata ikut dimuat walau di luar MAKS_ISU terbaru
        // (QC 16 Des: kasus SMAN 7 Malang tidak ketemu karena postingannya lebih lama dari 2.000 alert terakhir).
        $kata = preg_split('/\s+/u', trim((string) $cari), -1, PREG_SPLIT_NO_EMPTY);
        if ($this->terpotong && $kata !== []) {
            // Semua kata di satu postingan atau di judul topik (aturan saring()); satu syarat per tabel jauh lebih cepat
            // daripada whereHas per kata (produksi 13 ribu alert: 0,2 detik vs 6 detik).
            $postingan = DB::table('sumber_konten')->select('id');
            $judul = DB::table('kejadian')->select('id');
            foreach ($kata as $k) {
                $postingan->whereMirip('teks', $k);
                $judul->whereMirip('judul', $k);
            }
            $lama = $this->dalamJendela($dasar(), $jendela)->where('isu.id', '<', $dalamJendela->min('id'))
                ->where(fn ($q) => $q->whereIn('isu.kejadian_id', $judul)->orWhereIn('isu.id', DB::table('mention')->whereIn('sumber_konten_id', $postingan)->select('isu_id')))
                ->latest('id')->limit(self::MAKS_ISU)->get();
            // Kini hanya terpotong bila alert lama yang cocok pun melebihi batas.
            $this->terpotong = $lama->count() >= self::MAKS_ISU;
            $dalamJendela = $dalamJendela->concat($lama);
        }

        // Alert lain milik kejadian yang sama ikut, walau postingannya di luar jendela, supaya angka topik utuh.
        $idKejadian = $dalamJendela->pluck('kejadian_id')->filter()->unique();
        $isu = $dalamJendela->concat($idKejadian->isEmpty() ? [] : $dasar()->whereIn('kejadian_id', $idKejadian)->whereNotIn('id', $dalamJendela->pluck('id'))->get())->values();

        return $this->rakit($isu);
    }

    private const RELASI = ['kataKunci:id,topik', 'satuanWilayah:id,nama,path,jenis', 'kejadian', 'tiket:id,isu_id,nomor,status'];

    /** Alert berpostingan yang masuk sistem (isu.created_at) dalam jendela, aturan yang sama dengan Data Sentimen dan Ringkasan. */
    private function dalamJendela(\Illuminate\Database\Eloquent\Builder $isu, ?array $jendela): \Illuminate\Database\Eloquent\Builder
    {
        return $isu->whereHas('sumber')->when($jendela[0] ?? null, fn ($q, $v) => $q->where('isu.created_at', '>=', $v))
            ->when($jendela[1] ?? null, fn ($q, $v) => $q->where('isu.created_at', '<', $v));
    }

    /**
     * Indeks semua kartu dalam jendela, dihitung database (lihat IndeksTopik); tidak dibatasi MAKS_ISU.
     * Kartu yang akan tampil dimuat lengkap lewat muat().
     *
     * @param  array{0: ?\DateTimeInterface, 1: ?\DateTimeInterface}|null  $jendela
     */
    public function indeks(Pengguna $pengguna, ?array $jendela = null): IndeksTopik
    {
        $this->terpotong = false;

        return new IndeksTopik($this->dalamJendela($this->cakupan->isu($pengguna), $jendela), $this->cakupan->isu($pengguna));
    }

    /**
     * Kartu lengkap untuk baris IndeksTopik::halaman(), dalam urutan yang sama.
     *
     * @param  Collection<int, array<string, mixed>>  $baris
     * @return Collection<int, array<string, mixed>>
     */
    public function muat(Pengguna $pengguna, Collection $baris): Collection
    {
        if ($baris->isEmpty()) {
            return collect();
        }
        $isu = $this->cakupan->isu($pengguna)->whereIntegerInRaw('isu.id', $baris->flatMap(fn (array $b) => $b['isu_id'])->all())->with(self::RELASI)->get();
        $kartu = $this->rakit($isu)->keyBy('kunci');

        return $baris->map(fn (array $b) => $kartu[$b['kunci']] ?? null)->filter()->values();
    }

    /** Kartu satu Kejadian dalam cakupan pengguna, atau null bila tidak ada alert yang boleh dilihat. */
    public function kartuKejadian(Pengguna $pengguna, int $id): ?array
    {
        $isu = $this->cakupan->isu($pengguna)->where('kejadian_id', $id)->with(self::RELASI)->get();

        return $isu->isEmpty() ? null : $this->rakit($isu)->first();
    }

    /**
     * @param  array{q?: string, level?: list<string>|string|null, wilayah?: ?list<int>, kategori?: ?string, jenis?: ?string, platform?: ?string}  $f
     * @param  list<string>  $kecuali saringan yang dilewati (untuk hitungan pilihan lain)
     */
    public function saring(Collection $kartu, array $f, array $kecuali = []): Collection
    {
        $ada = fn (string $k) => ! in_array($k, $kecuali, true) && ! empty($f[$k]);

        return $kartu->filter(function (array $k) use ($f, $ada) {
            if ($ada('level') && ! in_array($k['level']->value, (array) $f['level'], true)) {
                return false;
            }
            if ($ada('kategori') && ($k['kategori'] ?? '') !== $f['kategori']) {
                return false;
            }
            if ($ada('jenis') && \App\Support\Kategori::jenis($k['kategori'] ?? null) !== $f['jenis']) {
                return false;
            }
            // shortcut: wilayah kartu = wilayah alert utamanya, bukan gabungan seluruh wilayah alert dalam kejadian.
            if ($ada('wilayah') && ! in_array($k['wilayah_id'], $f['wilayah'], true)) {
                return false;
            }
            if ($ada('platform') && $k['sumber']->whereIn('platform', \App\Enums\Platform::kelompok($f['platform']))->isEmpty()) {
                return false;
            }
            if ($ada('q')) {
                $kepala = $k['judul']."\n".$k['remah']->pluck('nama')->implode(' ')."\n".$k['tiket']->pluck('nomor')->implode(' ');
                // Nama akun hanya cocok bila diketik utuh: "kucing" tidak menemukan postingan akun "kucingrandom".
                $akun = $k['sumber']->map(fn ($s) => mb_strtolower(ltrim((string) $s->akun, '@')))->all();
                // Semua kata harus ada di judul/wilayah/tiket ditambah satu postingan yang sama. Kata yang tersebar di postingan berbeda
                // tidak dihitung: topik ratusan berita dulu cocok dengan judul kasus lain (QC 16 Des, SMAN 7 Malang vs asrama Kendari).
                if (! self::cocokSemua($kepala, $f['q'], $akun) && ! $k['sumber']->contains(fn ($s) => self::cocokSemua($kepala."\n".$s->teks, $f['q'], $akun))) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    /** Tiap kata dicari sendiri, urutan bebas: "paman silva" sama dengan "silva paman". Ejaan mirip seperti Antrean masuk. */
    private static function cocokSemua(string $teks, string $q, array $akun = []): bool
    {
        foreach (preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) as $kata) {
            if (! \App\Support\Mirip::cocok($teks, $kata) && ! in_array(mb_strtolower(ltrim($kata, '@')), $akun, true)) {
                return false;
            }
        }

        return true;
    }

    /** @param  ?string  $q  kata cari: topik yang judulnya memuat semua kata tampil paling atas */
    public function urut(Collection $kartu, string $urut, bool $levelDulu = false, ?string $q = null): Collection
    {
        // Saat filter Level dipakai: level dulu (Kritis di atas), baru waktu di dalam tiap level.
        $arah = $urut === 'terlama' ? 1 : -1;
        // Urutan level eksplisit menggantikan "level dulu"; waktu tetap terbaru di dalam tiap level.
        $naik = $urut === 'level_naik';
        $levelUrut = in_array($urut, ['level_naik', 'level_turun'], true);

        return $kartu->sortBy(fn (array $k) => [
            $q !== null && $q !== '' && ! self::cocokSemua($k['judul'], $q) ? 1 : 0,
            $levelUrut ? ($naik ? 1 : -1) * $k['level']->urutan() : ($levelDulu ? -$k['level']->urutan() : 0),
            $arah * $k['terakhir_at']->getTimestamp(),
        ])->values();
    }

    /**
     * Saringan platform berlaku sampai ke isi kartu (16 Des 2026): topik lolos bila punya postingan di kelompok itu, lalu sumber
     * yang ditampilkan, jumlah berita, tayangan, dan interaksinya hanya dari kelompok itu. Dulu Media lain menampilkan
     * sumber Instagram dan TikTok dari topik yang sama. Skor dan level topik tetap dari seluruh postingannya.
     */
    public static function sempit(array $k, ?string $platform): array
    {
        $kelompok = \App\Enums\Platform::kelompok($platform);
        if ($kelompok === []) {
            return $k;
        }
        $sumber = $k['sumber']->whereIn('platform', $kelompok)->values();
        if ($sumber->isEmpty()) {
            return $k;
        }

        return array_merge($k, [
            'sumber' => $sumber,
            'jumlah' => $sumber->count(),
            'engagement' => (int) $sumber->sum('engagement'),
            'impresi' => (int) $sumber->where('impresi_tersedia', true)->sum('impresi'),
            'inti' => $sumber->first(fn ($s) => filled($s->ringkasan_ai))?->ringkasan_ai ?? $k['inti'],
        ]);
    }

    /** Hitungan postingan per platform pada kartu yang lolos saringan. @return Collection<string, int> */
    public function hitungPlatform(Collection $kartu): Collection
    {
        // Postingan yang tertaut ke dua kartu dihitung sekali.
        return $kartu->flatMap(fn (array $k) => $k['sumber'])->unique('id')->countBy('platform')->sortDesc();
    }

    /**
     * Isi relasi sumber tanpa objek pivot: with('sumber') membuat satu model pivot per postingan, yang pada 2.000 alert
     * memakan lebih dari separuh memori halaman. Feed tidak membaca pivot; satu postingan dipakai bersama antar-alert.
     */
    private function muatSumber(Collection $isu): void
    {
        $pasangan = DB::table('mention')->whereIntegerInRaw('isu_id', $isu->modelKeys())->get(['isu_id', 'sumber_konten_id']);
        $sumber = SumberKonten::query()->whereIntegerInRaw('id', $pasangan->pluck('sumber_konten_id')->unique()->all())->get()->keyBy('id');
        $perIsu = $pasangan->groupBy('isu_id');
        $isu->each(fn (Isu $i) => $i->setRelation('sumber', ($perIsu[$i->id] ?? collect())
            ->map(fn ($p) => $sumber[$p->sumber_konten_id] ?? null)->filter()->values()->pipe(fn ($c) => $sumber->make($c->all()))));
    }

    /** Alert dikelompokkan per kejadian (atau sendiri bila tanpa kejadian), lalu dihitung lewat ringkasan() Kejadian. */
    private function rakit(Collection $isu): Collection
    {
        $this->muatSumber($isu);
        $isu = $isu->filter(fn (Isu $i) => $i->sumber->isNotEmpty())->values();
        $idSatuan = $isu->flatMap(fn (Isu $i) => array_filter(explode('/', (string) $i->satuanWilayah?->path)))->unique();
        $satuan = Satuan::query()->whereIn('id', $idSatuan)->get(['id', 'nama', 'jenis'])->keyBy('id');

        return $isu->groupBy(fn (Isu $i) => $i->kejadian_id ? 'k'.$i->kejadian_id : 'i'.$i->id)->map(function (Collection $kelompok, string $kunci) use ($satuan) {
            $ringkas = $this->kejadian->ringkasan($kelompok);
            $isuUrut = $kelompok->sortByDesc(fn (Isu $i) => [(int) $i->negatif(), $i->level->urutan(), $i->skor])->values();
            $utama = $isuUrut->first();
            // alasanLevel membaca relasi sumberLevel; isi dari sumber yang sudah dimuat agar tanpa kueri tambahan.
            $isuUrut->each(fn (Isu $i) => $i->setRelation('sumberLevel', $i->sumber));
            $sumber = $ringkas['baris']->pluck('sumber')->sortByDesc(fn ($s) => [$s->engagement, $s->diambil_pada])->values();
            $tiket = $isuUrut->flatMap(fn (Isu $i) => $i->tiket)->sortBy('id')->unique('id')->values();
            $remah = collect(array_filter(explode('/', (string) $utama->satuanWilayah?->path)))->map(fn ($id) => $satuan->get((int) $id))
                ->filter(fn (?Satuan $s) => $s && in_array($s->jenis, ['polda', 'polres', 'polresta', 'polrestabes', 'polsek'], true))->values();

            return [
                'kunci' => $kunci, 'kejadian_id' => $utama->kejadian_id,
                'judul' => $utama->kejadian?->judul ?? $utama->judul(),
                'level' => $utama->level, 'kategori' => $utama->topik(),
                'skor' => $ringkas['skor'], 'jumlah' => $ringkas['jumlah'], 'engagement' => $ringkas['engagement'], 'impresi' => $ringkas['impresi'],
                'terakhir_at' => $ringkas['baris']->last()['sumber']->diambil_pada,
                'wilayah_id' => $utama->satuan_wilayah_id,
                'sumber' => $sumber, 'isu' => $isuUrut, 'utama' => $utama, 'tiket' => $tiket, 'remah' => $remah,
                'inti' => $sumber->first(fn ($s) => filled($s->ringkasan_ai))?->ringkasan_ai,
                'tanpaTiket' => $isuUrut->reject(fn (Isu $i) => $i->tiket->isNotEmpty())->count(),
                'alasan' => $utama->rincianAlasan(),
            ];
        })->values();
    }
}
