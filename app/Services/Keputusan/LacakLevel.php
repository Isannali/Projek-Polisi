<?php

namespace App\Services\Keputusan;

use App\Enums\Hak;
use App\Enums\LevelIsu;
use App\Enums\PeranKode;
use App\Enums\StatusTiket;
use App\Models\Isu;
use App\Models\Pengguna;
use App\Models\Satuan;
use App\Models\Tiket;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menu Penunjang keputusan (tingkat Mabes): riwayat level alert, nilai hasil penanganan tiket per Polda, dan prakiraan
 * alert yang sedang naik. Semua angka dihitung di sini; mesin autonomus hanya membahasakannya.
 */
class LacakLevel
{
    public const JAM_PRAKIRAAN = 24;

    /** Persen perubahan total skor dalam 24 jam yang baru disebut memanas atau mereda; di bawahnya stabil. */
    private const AMBANG_ARAH = 5;

    /** Hanya penugasan tingkat Mabes (atau Super Admin) pemegang hak Indeks Kinerja. */
    public static function bolehLihat(Pengguna $pengguna): bool
    {
        return $pengguna->perananAktif()->contains(fn ($item) => in_array(Hak::MenuKpi->value, $item->hak, true)
            && ($item->peran === PeranKode::SuperAdmin || $item->cakupan->jenis === 'mabes'));
    }

    /** Satu titik jejak. Kegagalan mencatat tidak boleh menggagalkan perhitungan level. */
    public static function catat(Isu $isu): void
    {
        try {
            $level = $isu->level instanceof LevelIsu ? $isu->level->value : (string) $isu->level;
            DB::table('isu_level_log')->insert(['isu_id' => $isu->id, 'level' => $level, 'skor' => (float) $isu->skor, 'pada' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Nilai penanganan satu tiket (keputusan klien 4 Desember 2026). Gagal berlaku begitu terjadi; nilai lain baru tetap
     * saat tiket ditutup. Dibuat saat Rendah/Sedang: naik ke Tinggi/Kritis = gagal, selain itu berhasil. Dibuat saat
     * Tinggi: naik ke Kritis = gagal, turun ke Rendah = berhasil, selain itu tidak dihitung. Dibuat saat Kritis: turun
     * ke Rendah = berhasil, selain itu dimaklumi.
     *
     * @return 'berhasil'|'gagal'|'dimaklumi'|'netral'|'berjalan'
     */
    public static function nilai(LevelIsu $awal, LevelIsu $puncak, LevelIsu $akhir, bool $ditutup, ?array $aturan = null): string
    {
        // Batasnya bisa diatur di Sistem › Poin & tiket; bawaannya keputusan klien di atas.
        $aturan ??= app(\App\Services\Konfigurasi\ParameterService::class)->aturan('hasil');
        $sampai = fn (string $kunci) => $akhir->urutan() <= LevelIsu::from($aturan[$kunci])->urutan();
        $gagal = match ($awal) {
            LevelIsu::Kritis => false,
            LevelIsu::Tinggi => $puncak === LevelIsu::Kritis,
            default => $puncak->urutan() >= LevelIsu::from($aturan['gagal_dari_bawah'])->urutan(),
        };

        return match (true) {
            $gagal => 'gagal',
            ! $ditutup => 'berjalan',
            $awal === LevelIsu::Kritis => $sampai('berhasil_kritis') ? 'berhasil' : 'dimaklumi',
            $awal === LevelIsu::Tinggi => $sampai('berhasil_tinggi') ? 'berhasil' : 'netral',
            default => 'berhasil',
        };
    }

    /**
     * Prakiraan dari riwayat skor: laju per jam pada kira-kira 2 jam terakhir, lalu jam sampai ambang level berikutnya.
     * shortcut: garis lurus dua titik, bukan model musiman; ganti bila jejak sudah berminggu-minggu dan perlu lebih teliti.
     *
     * @param  Collection<int, object{skor: float, pada: string}>  $titik  urut waktu
     * @param  ?LevelIsu  $plafon  level tertinggi yang diizinkan bukti (LevelOtomatis::plafon); di atasnya tidak diperkirakan walau skornya sampai
     * @return array{per_jam: float, ke: ?LevelIsu, jam: ?int}|null null bila jejak belum cukup (kurang dari 2 titik atau 1 jam)
     */
    public function prakiraan(Collection $titik, ?LevelIsu $plafon = null): ?array
    {
        // Alert baru dibuat dengan skor 0 sebelum dihitung; titik itu bukan kenaikan nyata dan tidak boleh terbaca
        // sebagai "naik 94 poin per jam".
        $titik = $titik->skipWhile(fn ($t) => (float) $t->skor == 0.0)->values();
        if ($titik->count() < 2) {
            return null;
        }
        // Laju diukur dari titik terakhir yang berumur paling sedikit 2 jam, supaya alert yang sudah melewati puncak
        // terbaca turun; bila jejak lebih pendek dari itu, dari titik pertama.
        $akhirPada = Carbon::parse($titik->last()->pada);
        $mulai = $titik->last(fn ($t) => Carbon::parse($t->pada)->lte($akhirPada->copy()->subHours(2))) ?? $titik->first();
        $jam = Carbon::parse($mulai->pada)->diffInMinutes($akhirPada, true) / 60;
        if ($jam < 1) {
            return null;
        }
        $kini = (float) $titik->last()->skor;
        $perJam = ($kini - (float) $mulai->skor) / $jam;
        $hasil = ['per_jam' => round($perJam, 2), 'ke' => null, 'jam' => null];
        foreach ($this->ambang() as $level => $batas) {
            if ($perJam > 0 && $batas > $kini && ($plafon === null || LevelIsu::from($level)->urutan() <= $plafon->urutan()) && ($butuh = ($batas - $kini) / $perJam) <= self::JAM_PRAKIRAAN) {
                return ['ke' => LevelIsu::from($level), 'jam' => max(1, (int) ceil($butuh))] + $hasil;
            }
        }

        return $hasil;
    }

    /**
     * Skor terkecil tiap level pada peringkat nasional terakhir (LevelOtomatis::terapkanPeringkat), urut naik.
     * Kosong sebelum peringkat pertama; level yang belum berisi (data masih sedikit) tidak punya garis.
     *
     * @return array<string, float>
     */
    public function ambang(): array
    {
        $batas = \App\Services\Ews\LevelOtomatis::peringkatTerakhir()['batas'] ?? [];

        // Satu desimal: angkanya ditulis di tepi grafik jejak.
        return array_map(fn ($b) => round($b, 1), array_filter(['sedang' => $batas['sedang'] ?? null, 'tinggi' => $batas['tinggi'] ?? null, 'kritis' => $batas['kritis'] ?? null], fn ($b) => $b !== null));
    }

    /**
     * Nilai penanganan tiap tiket beralert: level awal, puncak, dan akhir dibaca dari jejak, lalu dinilai self::nilai().
     * Dipakai /keputusan (semua Polda) dan /ringkasan (cakupan pengguna). Tiket harus memuat relasi `isu`.
     *
     * @param  Collection<int, Tiket>  $tiket
     * @return list<array{tiket: Tiket, awal: LevelIsu, puncak: LevelIsu, akhir: LevelIsu, nilai: string}>
     */
    public function nilaiTiket(Collection $tiket): array
    {
        $log = DB::table('isu_level_log')->whereIn('isu_id', $tiket->pluck('isu_id')->unique())->orderBy('pada')->get(['isu_id', 'level', 'pada'])->groupBy('isu_id');
        $selesai = StatusTiket::nilaiSelesai();
        $daftar = [];
        $parameter = app(\App\Services\Konfigurasi\ParameterService::class);
        foreach ($tiket as $t) {
            if ($t->isu === null) {
                continue;
            }
            $sampai = $t->ditutup_pada ?? now();
            $semua = $log[$t->isu_id] ?? collect();
            $levelPada = fn ($waktu) => ($titik = $semua->last(fn ($l) => Carbon::parse($l->pada)->lte($waktu))) ? LevelIsu::from($titik->level) : null;
            // Level awal dari jejak, bukan dari tingkat urgensi tiket (itu pilihan operator); urgensi hanya cadangan untuk
            // tiket yang dibuat sebelum jejak dicatat. Level akhir = level saat tiket ditutup; perubahan sesudahnya tidak ikut.
            $awal = $levelPada($t->created_at) ?? LevelIsu::tryFrom(strtolower((string) $t->tingkat_urgensi)) ?? $t->isu->level;
            $akhir = $levelPada($sampai) ?? $t->isu->level;
            $jejak = $semua->filter(fn ($l) => Carbon::parse($l->pada)->between($t->created_at, $sampai))->map(fn ($l) => LevelIsu::from($l->level));
            $puncak = $jejak->push($awal, $akhir)->sortByDesc(fn (LevelIsu $l) => $l->urutan())->first();
            $daftar[] = ['tiket' => $t, 'awal' => $awal, 'puncak' => $puncak, 'akhir' => $akhir,
                'nilai' => self::nilai($awal, $puncak, $akhir, in_array($t->status->value, $selesai, true),
                    // Tiket yang sudah ditutup dinilai dengan aturan yang berlaku saat ditutup.
                    $parameter->aturan('hasil', $t->ditutup_pada))];
        }

        return $daftar;
    }

    /**
     * Angka halaman untuk semua Polda: hasil penanganan tiket yang dibuat sejak $sejak, alert yang mencapai Kritis, dan
     * alert yang diperkirakan naik level.
     * shortcut: dihitung saat halaman dibuka dari paling banyak 3.000 tiket terbaru; pindah ke tabel rekap bila lebih.
     */
    public function ringkasan(CarbonInterface $sejak): array
    {
        $polda = Satuan::query()->where('jenis', 'polda')->orderBy('nama')->pluck('nama', 'id');
        $poldaDari = fn (?string $path) => collect(array_filter(explode('/', (string) $path)))->map(fn ($id) => (int) $id)->first(fn ($id) => $polda->has($id));
        $kosong = ['kritis' => 0, 'berhasil' => 0, 'gagal' => 0, 'dimaklumi' => 0, 'netral' => 0, 'berjalan' => 0];
        $baris = $polda->map(fn ($nama) => ['nama' => $nama] + $kosong)->all();
        $total = $kosong;

        $tiket = Tiket::query()->whereNotNull('isu_id')->where('created_at', '>=', $sejak)->latest('id')->limit(3000)
            ->with(['isu:id,level,ringkasan,kejadian_id', 'isu.kejadian:id,judul', 'satuanTujuan:id,nama,path'])->get();
        $daftar = [];
        foreach ($this->nilaiTiket($tiket) as $n) {
            $idPolda = $poldaDari($n['tiket']->satuanTujuan?->path);
            $total[$n['nilai']]++;
            if ($idPolda !== null) {
                $baris[$idPolda][$n['nilai']]++;
            }
            $daftar[] = ['polda' => $idPolda !== null ? $polda[$idPolda] : '-'] + $n;
        }

        $kritis = DB::table('isu_level_log')->join('isu', 'isu.id', '=', 'isu_level_log.isu_id')->leftJoin('satuan', 'satuan.id', '=', 'isu.satuan_wilayah_id')
            ->where('isu_level_log.level', LevelIsu::Kritis->value)->where('isu_level_log.pada', '>=', $sejak)
            ->distinct()->get(['isu_level_log.isu_id', 'satuan.path']);
        foreach ($kritis as $k) {
            $total['kritis']++;
            if (($idPolda = $poldaDari($k->path)) !== null) {
                $baris[$idPolda]['kritis']++;
            }
        }

        return ['total' => $total, 'polda' => array_values($baris), 'tiket' => array_slice($daftar, 0, 100), 'naik' => $this->akanNaik($poldaDari, $polda),
            'akurasi' => $this->akurasi($sejak, $poldaDari, $polda)];
    }

    /**
     * Ketepatan level otomatis, diukur dari keputusan operator sejak $sejak: alert yang dikirim sebagai peringatan dini
     * dihitung tepat, yang ditandai tidak relevan dihitung salah. "terlewat" = alert yang dikirim operator padahal
     * sistem menilainya Rendah. Alert yang belum diperiksa tidak ikut, jadi angkanya makin bermakna makin banyak putusan.
     * shortcut: memakai level alert sekarang, bukan level saat diputus; pakai isu_level_log bila selisihnya mulai mengganggu.
     *
     * @return array{level: array<string, array{tepat: int, salah: int}>, polda: list<array{nama: string, tepat: int, salah: int}>, terlewat: int, diputus: int}
     */
    private function akurasi(CarbonInterface $sejak, \Closure $poldaDari, Collection $polda): array
    {
        $level = array_fill_keys(['kritis', 'tinggi', 'sedang', 'rendah'], ['tepat' => 0, 'salah' => 0]);
        $perPolda = [];
        $baris = DB::table('isu')->leftJoin('satuan', 'satuan.id', '=', 'isu.satuan_wilayah_id')
            ->whereIn('isu.status_verifikasi', [\App\Enums\StatusVerifikasi::Dikirim->value, \App\Enums\StatusVerifikasi::TidakRelevan->value])
            ->where('isu.diverifikasi_pada', '>=', $sejak)->groupBy('isu.level', 'isu.status_verifikasi', 'satuan.path')
            ->selectRaw('isu.level, isu.status_verifikasi, satuan.path, count(*) as n')->get();
        foreach ($baris as $b) {
            $hasil = $b->status_verifikasi === \App\Enums\StatusVerifikasi::Dikirim->value ? 'tepat' : 'salah';
            if (isset($level[$b->level])) {
                $level[$b->level][$hasil] += (int) $b->n;
            }
            // Alert tanpa wilayah ditangani Mabes.
            $nama = ($id = $poldaDari($b->path)) !== null ? $polda[$id] : 'Mabes · semua wilayah';
            $perPolda[$nama] ??= ['nama' => $nama, 'tepat' => 0, 'salah' => 0];
            $perPolda[$nama][$hasil] += (int) $b->n;
        }

        return ['level' => $level, 'polda' => array_values($perPolda), 'terlewat' => $level['rendah']['tepat'],
            'diputus' => array_sum(array_map(fn (array $l) => $l['tepat'] + $l['salah'], $level))];
    }

    /** Alert yang menurut jejak 24 jam terakhir akan mencapai level berikutnya dalam 24 jam, yang tercepat di atas. */
    private function akanNaik(\Closure $poldaDari, Collection $polda): array
    {
        $naik = [];
        $jejak = DB::table('isu_level_log')->where('pada', '>=', now()->subDay())->orderBy('pada')->get(['isu_id', 'skor', 'pada'])->groupBy('isu_id');
        foreach ($jejak as $isuId => $titik) {
            $p = $this->prakiraan($titik);
            if ($p !== null && $p['ke'] !== null) {
                $naik[$isuId] = $p;
            }
        }
        uasort($naik, fn ($a, $b) => $a['jam'] <=> $b['jam']);
        $naik = array_slice($naik, 0, 20, true);

        return Isu::query()->whereIn('id', array_keys($naik))->with(['kejadian:id,judul', 'satuanWilayah:id,nama,path', 'sumber'])->get()
            // Skor yang naik belum tentu menaikkan level: Tinggi dan Kritis juga butuh jangkauan dan isi berat.
            ->filter(fn (Isu $isu) => $isu->level->urutan() < $naik[$isu->id]['ke']->urutan() && $naik[$isu->id]['ke']->urutan() <= app(\App\Services\Ews\LevelOtomatis::class)->plafon($isu->sumber)->urutan())
            ->map(function (Isu $isu) use ($naik, $poldaDari, $polda) {
                $idPolda = $poldaDari($isu->satuanWilayah?->path);

                return ['isu' => $isu, 'judul' => $isu->kejadian?->judul ?: $isu->ringkasan, 'polda' => $idPolda !== null ? $polda[$idPolda] : 'Mabes · semua wilayah'] + $naik[$isu->id];
            })->sortBy('jam')->values()->all();
    }

    /**
     * Kurva lonceng (Gauss) yang dicocokkan ke jejak skor: ln(skor) = a + b·t + c·t², t dalam jam sejak titik pertama.
     * Memberi perkiraan kapan puncak dan seberapa tinggi. Null bila titik kurang dari 3 atau jejak belum melengkung turun
     * (skor masih makin cepat naik), sehingga puncaknya belum bisa diperkirakan.
     * shortcut: kuadrat terkecil biasa pada sedikit titik; ganti dengan model yang divalidasi bila jejak sudah berbulan-bulan.
     *
     * @param  Collection<int, object{skor: float, pada: string}>  $titik  urut waktu
     * @return array{a: float, b: float, c: float, awal: int, puncak_t: int, puncak: float, sigma_jam: float}|null
     */
    public function lonceng(Collection $titik): ?array
    {
        $titik = $titik->filter(fn ($t) => (float) $t->skor > 0)->values();
        if ($titik->count() < 3) {
            return null;
        }
        $awal = Carbon::parse($titik->first()->pada)->timestamp;
        [$n, $s1, $s2, $s3, $s4, $y0, $y1, $y2] = [$titik->count(), 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0];
        foreach ($titik as $t) {
            $x = (Carbon::parse($t->pada)->timestamp - $awal) / 3600;
            $y = log((float) $t->skor);
            $s1 += $x; $s2 += $x ** 2; $s3 += $x ** 3; $s4 += $x ** 4;
            $y0 += $y; $y1 += $x * $y; $y2 += $x ** 2 * $y;
        }
        // Persamaan normal 3×3, diselesaikan dengan aturan Cramer.
        $det = fn (array $m) => $m[0][0] * ($m[1][1] * $m[2][2] - $m[1][2] * $m[2][1]) - $m[0][1] * ($m[1][0] * $m[2][2] - $m[1][2] * $m[2][0]) + $m[0][2] * ($m[1][0] * $m[2][1] - $m[1][1] * $m[2][0]);
        $m = [[$n, $s1, $s2], [$s1, $s2, $s3], [$s2, $s3, $s4]];
        $d = $det($m);
        if (abs($d) < 1e-9) {
            return null;
        }
        $ganti = fn (int $k) => array_map(fn (array $baris, float $y) => array_replace($baris, [$k => $y]), $m, [$y0, $y1, $y2]);
        [$a, $b, $c] = [$det($ganti(0)) / $d, $det($ganti(1)) / $d, $det($ganti(2)) / $d];
        if ($c > -1e-6) {
            return null;
        }
        $puncakJam = -$b / (2 * $c);
        $sigma = sqrt(-1 / (2 * $c));
        // Puncak yang terlalu jauh dari data hanyalah ekstrapolasi kosong.
        $puncak = exp($a - $b ** 2 / (4 * $c));
        // Puncak di atas 100% berarti jejak masih naik terus; kurva seperti itu menyesatkan, jadi dianggap belum terbaca.
        if ($puncakJam < -72 || $puncakJam > 24 * 14 || $sigma > 24 * 14 || $puncak > 100) {
            return null;
        }

        return ['a' => $a, 'b' => $b, 'c' => $c, 'awal' => $awal, 'puncak_t' => (int) round($awal + $puncakJam * 3600),
            'puncak' => round($puncak, 1), 'sigma_jam' => round($sigma, 2)];
    }

    /** Titik grafik satu alert: jejak skor (paling banyak 200 titik terbaru), prakiraan, kurva lonceng, peristiwa, putusan, dan bacaan berkalimat. */
    public function grafik(Isu $isu): array
    {
        $titik = DB::table('isu_level_log')->where('isu_id', $isu->id)->orderByDesc('pada')->limit(200)->get(['level', 'skor', 'pada'])->reverse()->values();
        $prakiraan = $this->prakiraan($titik->filter(fn ($t) => Carbon::parse($t->pada)->gte(now()->subDay()))->values(), app(\App\Services\Ews\LevelOtomatis::class)->plafon($isu->sumber));
        $penanda = $this->penanda($isu);
        // Kurva "tanpa penanganan" dicocokkan ke jejak sebelum tiket bila titiknya cukup; selain itu ke seluruh jejak.
        $sebelumTiket = $penanda !== [] ? $this->lonceng($titik->filter(fn ($t) => Carbon::parse($t->pada)->lte($penanda[0]['pada']))->values()) : null;
        $lonceng = $sebelumTiket ?? $this->lonceng($titik);
        if ($isu->anomali_pada) {
            $penanda[] = ['pada' => $isu->anomali_pada, 'label' => 'Lonjakan'];
        }

        return ['titik' => $titik, 'prakiraan' => $prakiraan, 'ambang' => $this->ambang(), 'penanda' => $penanda,
            'lonceng' => $lonceng, 'lonceng_sebelum_tiket' => $sebelumTiket !== null,
            'putusan' => $this->putusan($titik, $prakiraan, $lonceng),
            'cerita' => $this->cerita($titik, $prakiraan, array_values(array_filter($penanda, fn ($m) => $m['label'] !== 'Lonjakan')), $lonceng, $titik->count() < 2 ? $this->alasanTidakDicek($isu) : null)];
    }

    /**
     * Kenapa skor alert ini tidak akan berubah lagi (QC 15 Des): sumbernya hanya berita, atau semua postingan medsosnya sudah lewat umur
     * pantau. Null bila masih ada postingan yang dicek ulang. Kalimatnya tidak lebih panjang dari kalimat bawaan, karena tampil di kartu Ringkasan.
     * shortcut: syarat disalin dari PantauViral::jatuhTempo (platform dan umur); samakan bila aturan Pantau viral berubah.
     */
    private function alasanTidakDicek(Isu $isu): ?string
    {
        $medsos = $isu->sumber->filter(fn ($p) => in_array($p->platform, array_map(fn ($x) => $x->value, \App\Services\Ingesti\PantauViral::PLATFORM), true));
        $umur = (int) config('ews.pantau.umur_hari');

        return match (true) {
            $isu->sumber->isEmpty() => null,
            $medsos->isEmpty() => 'Sumbernya berita online, jadi tidak dicek ulang dan grafiknya tidak muncul.',
            $medsos->every(fn ($p) => $p->diambil_pada?->lt(now()->subDays($umur))) => "Postingan lewat $umur hari, jadi tidak dicek ulang dan grafiknya tidak muncul.",
            default => null,
        };
    }

    /**
     * Kurva gabungan: jumlah alert terbuka berlevel Tinggi atau Kritis dalam cakupan per jam (tiap alert memakai level
     * terakhirnya pada jam itu), 7 hari terakhir, dengan prakiraan garis lurus 24 jam. Bentuk keluaran sama dengan grafik().
     * Yang dihitung jumlah alert, bukan jumlah skor: total skor ikut naik tiap kali data rendah bertambah, sehingga
     * tidak bisa dibaca sebagai keadaan memanas. Kunci 'skor' dan 'poin' di keluaran berisi jumlah alert itu.
     * Sebelum jejak mulai dicatat, alert dianggap berlevel sama dengan catatan pertamanya sejak alert itu dibuat.
     * Alert selesai (tiketnya berstatus akhir, atau dinilai tidak relevan) keluar dari tumpukan pada jam selesainya,
     * supaya kurva turun ketika penanganan berhasil. 'sumber' merinci perubahan 24 jam terakhir: alert baru, alert lama
     * yang naik ke Tinggi/Kritis, yang turun dari sana, dan yang selesai; 'penyumbang' (berskor tertinggi dulu) dan
     * 'per_satuan' menyebut siapa pendorong kenaikannya.
     * shortcut: membaca seluruh jejak dalam cakupan tiap halaman dibuka (dialirkan, tidak ditampung); pindah ke tabel
     * rekap per jam bila halaman Ringkasan mulai lambat.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Isu>  $cakupanIsu
     */
    public function gabungan(\Illuminate\Database\Eloquent\Builder $cakupanIsu): array
    {
        $selesai = DB::table('tiket')->whereIn('status', StatusTiket::nilaiSelesai())
            ->whereIn('isu_id', (clone $cakupanIsu)->toBase()->reorder()->select('isu.id'))
            ->groupBy('isu_id')->selectRaw('isu_id, min(coalesce(ditutup_pada, updated_at)) as pada')->pluck('pada', 'isu_id');
        $baris = (clone $cakupanIsu)->toBase()->reorder()->join('isu_level_log as jejak', 'jejak.isu_id', '=', 'isu.id')
            ->orderBy('isu.id')->orderBy('jejak.pada')->orderBy('jejak.id')
            ->select(['isu.id', 'isu.created_at', 'isu.satuan_wilayah_id', 'isu.status_verifikasi', 'isu.diverifikasi_pada', 'isu.updated_at', 'jejak.skor', 'jejak.level', 'jejak.pada'])->cursor();
        [$kini, $batas] = [now()->timestamp, now()->subDay()->timestamp];
        [$perJam, $jumlah, $naikPerAlert, $perSatuan] = [[], 0, [], []];
        $sumber = array_fill_keys(['baru', 'naik', 'turun', 'selesai'], ['poin' => 0.0, 'alert' => 0]);
        // Keadaan alert yang sedang dibaca: [id, nilai terakhir (1 bila Tinggi/Kritis), waktu terakhir, nilai pada batas 24 jam,
        // waktu selesai, satuan, skor terakhir].
        $a = null;
        $tutup = function () use (&$a, &$perJam, &$jumlah, &$naikPerAlert, &$perSatuan, &$sumber, $batas) {
            if ($a === null) {
                return;
            }
            [$id, $skor, $waktu, $skorBatas, $usai, $satuan, $skorAsli] = $a;
            if ($usai !== null) {
                $perJam[intdiv($usai, 3600)] = ($perJam[intdiv($usai, 3600)] ?? 0.0) - $skor;
                // Yang selesai sebelum batas 24 jam sudah di luar tumpukan sejak itu.
                [$skor, $skorBatas] = [0.0, $usai <= $batas ? 0.0 : $skorBatas];
            } else {
                $jumlah++;
            }
            if (($selisih = $skor - $skorBatas) == 0.0) {
                return;
            }
            $jenis = match (true) {
                $usai !== null => 'selesai',
                $skorBatas === null => 'baru',
                default => $selisih > 0 ? 'naik' : 'turun',
            };
            $sumber[$jenis] = ['poin' => $sumber[$jenis]['poin'] + $selisih, 'alert' => $sumber[$jenis]['alert'] + 1];
            if ($selisih > 0) {
                $naikPerAlert[$id] = $skorAsli;
                // Kunci 0: alert belum berwilayah (tanggung jawab Mabes).
                $perSatuan[(int) $satuan] = ($perSatuan[(int) $satuan] ?? 0.0) + $selisih;
            }
        };
        foreach ($baris as $b) {
            $waktu = strtotime((string) $b->pada);
            if ($b->id !== ($a[0] ?? null)) {
                $tutup();
                $waktu = min($waktu, strtotime((string) $b->created_at) ?: $waktu);
                $usai = isset($selesai[$b->id]) ? strtotime((string) $selesai[$b->id])
                    : ($b->status_verifikasi === \App\Enums\StatusVerifikasi::TidakRelevan->value ? strtotime((string) ($b->diverifikasi_pada ?? $b->updated_at)) : null);
                // Skor batas null: alert belum ada 24 jam lalu (alert baru).
                $a = [$b->id, 0.0, $waktu, null, $usai ?: null, $b->satuan_wilayah_id, 0.0];
            }
            // Catatan skor setelah alert selesai tidak menunda keluarnya dari tumpukan.
            if ($a[4] !== null && $waktu > $a[4]) {
                continue;
            }
            $jam = intdiv($waktu, 3600);
            $nilai = in_array($b->level, [LevelIsu::Tinggi->value, LevelIsu::Kritis->value], true) ? 1.0 : 0.0;
            $perJam[$jam] = ($perJam[$jam] ?? 0.0) + $nilai - $a[1];
            [$a[1], $a[2], $a[6]] = [$nilai, $waktu, (float) $b->skor];
            if ($waktu <= $batas) {
                $a[3] = $nilai;
            }
        }
        $tutup();

        $titik = collect();
        if ($perJam !== []) {
            ksort($perJam);
            [$total, $mulai] = [0.0, intdiv($kini, 3600) - 24 * 7];
            foreach ($perJam as $jam => $selisih) {
                if ($jam < $mulai) {
                    $total += $selisih;
                }
            }
            for ($jam = max($mulai, array_key_first($perJam)); $jam <= intdiv($kini, 3600); $jam++) {
                $total += $perJam[$jam] ?? 0.0;
                // Titik di akhir jamnya; jam yang sedang berjalan di saat ini.
                $titik->push((object) ['skor' => round($total, 1), 'level' => null, 'pada' => date('Y-m-d H:i:s', min(($jam + 1) * 3600, $kini))]);
            }
        }

        // Jejak kurang dari satu jam belum diperkirakan (aturan prakiraan()). Lajunya sendiri dari perubahan 24 jam penuh:
        // laju 2 jam terakhir membuat satu alert baru atau satu tiket selesai terbaca sebagai lonjakan seharian.
        $prakiraan = $this->prakiraan($titik->filter(fn ($t) => Carbon::parse($t->pada)->gte(now()->subDay()))->values());
        $ubah = array_sum(array_column($sumber, 'poin'));
        $laju = $ubah / 24;
        $prakiraan = $prakiraan === null ? null : ['per_jam' => round($laju, 2)] + $prakiraan;
        $skorKini = (float) ($titik->last()->skor ?? 0);
        $depan = max(0.0, $skorKini + $laju * self::JAM_PRAKIRAAN);
        // Sumbu tegak mengikuti rentang datanya (bukan dari nol) supaya gerak beberapa persen tetap terbaca.
        [$bawah, $atas] = [min($titik->min('skor') ?? 0, $depan), max($titik->max('skor') ?? 0, $depan)];
        $ruang = max(1.0, ($atas - $bawah) * 0.2);
        $angka = fn (float $n) => number_format($n, 0, ',', '.');
        $persen = fn (float $n) => number_format(abs($n), 1, ',', '.').'%';

        // Arah dibaca dari prakiraan 24 jam terhadap total kini; gerak di bawah ambang disebut stabil, bukan memanas.
        $ubahDepan = $skorKini > 0 ? ($depan - $skorKini) / $skorKini * 100 : 0.0;
        $putusan = match (true) {
            $prakiraan === null => ['kode' => 'tunggu', 'label' => 'Menunggu data', 'fase' => 'Data belum cukup'],
            $ubahDepan >= self::AMBANG_ARAH => ['kode' => 'pantau', 'label' => 'Memanas', 'fase' => 'Sentimen Tinggi/Kritis diperkirakan dari '.$angka($skorKini).' menjadi sekitar '.$angka($depan).' dalam 24 jam'],
            $ubahDepan <= -self::AMBANG_ARAH => ['kode' => 'mereda', 'label' => 'Mereda', 'fase' => 'Sentimen Tinggi/Kritis diperkirakan dari '.$angka($skorKini).' menjadi sekitar '.$angka($depan).' dalam 24 jam'],
            default => ['kode' => 'tahan', 'label' => 'Stabil', 'fase' => 'Jumlah sentimen Tinggi/Kritis diperkirakan berubah kurang dari '.self::AMBANG_ARAH.'% dalam 24 jam'],
        };

        // Perubahan 24 jam terakhir dan asalnya, dalam satu kalimat untuk kedua halaman pemakai.
        $lalu = $skorKini - $ubah;
        $bagian = array_filter([
            $sumber['baru']['alert'] ? '+'.$angka($sumber['baru']['alert']).' sentimen baru' : null,
            $sumber['naik']['alert'] ? '+'.$angka($sumber['naik']['alert']).' sentimen lama yang naik level' : null,
            $sumber['turun']['alert'] ? '−'.$angka($sumber['turun']['alert']).' sentimen yang turun level' : null,
            $sumber['selesai']['alert'] ? '−'.$angka($sumber['selesai']['alert']).' sentimen yang selesai' : null,
        ]);
        $sumberTeks = $bagian === [] ? 'Dalam 24 jam terakhir jumlah sentimen Tinggi/Kritis tidak berubah.'
            : '24 jam terakhir sentimen Tinggi/Kritis '.($ubah == 0.0 ? 'tetap' : ($ubah > 0 ? 'bertambah ' : 'berkurang ').$angka(abs($ubah)).($lalu > 0 ? ' ('.$persen($ubah / $lalu * 100).')' : '')).': '.implode(', ', $bagian).'.';

        arsort($naikPerAlert);
        $teratas = array_slice($naikPerAlert, 0, 3, true);
        $isuTeratas = Isu::query()->whereKey(array_keys($teratas))->with(['kejadian:id,judul', 'satuanWilayah:id,nama'])->get()->keyBy('id');
        $penyumbang = [];
        foreach ($teratas as $id => $poin) {
            isset($isuTeratas[$id]) ? $penyumbang[] = ['isu' => $isuTeratas[$id], 'poin' => round($poin, 1)] : null;
        }

        $cerita = match (true) {
            $titik->isEmpty() => ['Level sentimen dalam wilayah Anda belum dicatat.'],
            $prakiraan === null => ['Level '.$angka($jumlah).' sentimen terbuka baru tercatat kurang dari satu jam. Grafik dan perkiraan muncul setelah satu jam data.'],
            default => ['Dari '.$angka($jumlah).' sentimen terbuka, '.$angka($skorKini).' berlevel Tinggi atau Kritis, '
                .($ubah == 0.0 ? 'tidak berubah dalam 24 jam terakhir.' : ($ubah > 0 ? 'bertambah ' : 'berkurang ').$angka(abs($ubah)).' dalam 24 jam terakhir. Bila kecepatan ini bertahan, 24 jam lagi sekitar '.$angka($depan).' sentimen.'),
                $sumberTeks, 'Sentimen yang tiket ini selesai atau dinilai tidak relevan tidak lagi dihitung sejak jam selesainya.'],
        };

        return ['titik' => $titik, 'prakiraan' => $prakiraan, 'ambang' => [], 'penanda' => [], 'lonceng' => null, 'lonceng_sebelum_tiket' => false,
            'putusan' => $putusan, 'cerita' => $cerita, 'jumlah' => $jumlah, 'depan' => round($depan),
            'sumber' => $sumber, 'sumber_teks' => $sumberTeks, 'penyumbang' => $penyumbang, 'per_satuan' => $perSatuan,
            'dasar' => max(0.0, $bawah - $ruang), 'maks' => $atas + $ruang, 'satuan' => ' sentimen', 'label' => 'Sentimen Tinggi/Kritis terbuka', 'jam_depan' => self::JAM_PRAKIRAAN];
    }

    /**
     * Putusan satu kata untuk alert ini beserta fasenya pada siklus viral.
     *
     * @return array{kode: string, label: string, fase: string}
     */
    private function putusan(Collection $titik, ?array $prakiraan, ?array $lonceng): array
    {
        if ($titik->count() < 2) {
            return ['kode' => 'tunggu', 'label' => 'Menunggu data', 'fase' => 'Data belum cukup'];
        }
        $laju = (float) ($prakiraan['per_jam'] ?? 0);
        $lewatPuncak = $lonceng !== null && $lonceng['puncak_t'] <= now()->timestamp;
        $tinggi = in_array($titik->last()->level, [LevelIsu::Tinggi->value, LevelIsu::Kritis->value], true);

        return match (true) {
            ($prakiraan['ke'] ?? null) !== null || ($laju > 0 && $tinggi) => ['kode' => 'tangani', 'label' => 'Tangani sekarang', 'fase' => 'Naik menuju puncak'],
            $laju > 0 => ['kode' => 'pantau', 'label' => 'Pantau ketat', 'fase' => 'Mulai naik'],
            $laju < 0 || $lewatPuncak => ['kode' => 'mereda', 'label' => 'Mereda', 'fase' => 'Sudah melewati puncak'],
            default => ['kode' => 'tahan', 'label' => 'Tertahan', 'fase' => 'Skor tidak bergerak'],
        };
    }

    /** Peristiwa tiket pertama alert ini, untuk ditandai di grafik. @return list<array{pada: CarbonInterface, label: string}> */
    private function penanda(Isu $isu): array
    {
        $tiket = Tiket::query()->where('isu_id', $isu->id)->oldest('id')->with('statusLog')->first();
        if ($tiket === null) {
            return [];
        }
        $mulai = $tiket->statusLog->first(fn ($log) => $log->ke === StatusTiket::DalamPenanganan)?->waktu;

        return array_values(array_filter([
            ['pada' => $tiket->created_at, 'label' => 'Tiket dibuat'],
            $mulai ? ['pada' => $mulai, 'label' => 'Mulai ditangani'] : null,
            $tiket->ditutup_pada ? ['pada' => $tiket->ditutup_pada, 'label' => 'Tiket ditutup'] : null,
        ]));
    }

    /** Bacaan grafik dalam kalimat, dari aturan tetap (tanpa mesin autonomus). @return list<string> */
    private function cerita(Collection $titik, ?array $prakiraan, array $penanda, ?array $lonceng = null, ?string $alasanTidakDicek = null): array
    {
        if ($titik->count() < 2) {
            return [($titik->isEmpty() ? 'Skor sentimen ini belum dicatat' : 'Skor sentimen ini baru dicatat sekali, pada '.\App\Support\Zona::waktu(Carbon::parse($titik->first()->pada), 'j M H.i'))
                .'. '.($alasanTidakDicek ?? 'Grafik dan perkiraan muncul setelah pengambilan data berikutnya mengubah skornya.').' Angka dan saran di bawah sudah berlaku.'];
        }
        $persen = fn ($skor) => number_format((float) $skor, 0, ',', '.').'%';
        $level = fn ($t) => LevelIsu::from($t->level)->label();
        [$awal, $akhir, $puncak] = [$titik->first(), $titik->last(), $titik->sortByDesc('skor')->first()];
        $kalimat = ['Skor bergerak dari '.$persen($awal->skor).' ('.$level($awal).') ke '.$persen($akhir->skor).' ('.$level($akhir).') dalam '
            .Carbon::parse($awal->pada)->locale('id')->diffForHumans(Carbon::parse($akhir->pada), true).', dengan puncak '.$persen($puncak->skor).'.'];

        if ($penanda === []) {
            $kalimat[] = 'Belum ada tiket untuk sentimen ini.';
        } else {
            $saatTiket = $titik->last(fn ($t) => Carbon::parse($t->pada)->lte($penanda[0]['pada'])) ?? $awal;
            $selisih = round((float) $akhir->skor - (float) $saatTiket->skor);
            $kalimat[] = match (true) {
                $selisih < 0 => 'Sejak tiket dibuat skor turun '.abs($selisih).' poin. Penanganan menahan sentimen ini.',
                $selisih > 0 => 'Sejak tiket dibuat skor masih naik '.$selisih.' poin. Penanganan belum menahan sentimen ini.',
                default => 'Sejak tiket dibuat skor tertahan.',
            };
        }

        $kalimat[] = match (true) {
            ($prakiraan['ke'] ?? null) !== null => 'Bila kenaikan +'.number_format($prakiraan['per_jam'], 1, ',', '.').' poin per jam bertahan, sentimen ini mencapai '
                .$prakiraan['ke']->label().' dalam sekitar '.$prakiraan['jam'].' jam. Disarankan ditangani sekarang.',
            ($prakiraan['per_jam'] ?? 0) < 0 => 'Saat ini skor turun '.number_format(abs($prakiraan['per_jam']), 1, ',', '.').' poin per jam.',
            ($prakiraan['per_jam'] ?? 0) > 0 => 'Skor masih naik '.number_format($prakiraan['per_jam'], 1, ',', '.').' poin per jam'
                .($akhir->level === LevelIsu::Kritis->value ? ', dan sentimen ini sudah di level tertinggi.' : ', tetapi belum melewati batas level berikutnya dalam '.self::JAM_PRAKIRAAN.' jam.'),
            default => 'Tidak ada tanda naik level dalam '.self::JAM_PRAKIRAAN.' jam ke depan.',
        };

        if ($lonceng !== null) {
            $kapan = Carbon::createFromTimestamp($lonceng['puncak_t'])->timezone(\App\Support\Zona::nama())->translatedFormat('d M H.i');
            $kalimat[] = $lonceng['puncak_t'] > now()->timestamp
                ? 'Menurut hitungan sistem, puncaknya diperkirakan sekitar '.$kapan.' pada skor sekitar '.$persen($lonceng['puncak']).', lalu mereda.'
                : 'Menurut hitungan sistem, puncaknya sudah lewat ('.$kapan.', sekitar '.$persen($lonceng['puncak']).').';
        }

        return $kalimat;
    }
}
