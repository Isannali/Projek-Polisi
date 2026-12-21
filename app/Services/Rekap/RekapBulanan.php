<?php

namespace App\Services\Rekap;

use App\Enums\Hak;
use App\Enums\LevelIsu;
use App\Enums\PeranKode;
use App\Enums\StatusTiket;
use App\Models\Isu;
use App\Models\PengambilanLog;
use App\Models\Pengguna;
use App\Models\RekapBulanan as RekapModel;
use App\Models\SumberKonten;
use App\Models\Tiket;
use App\Models\TiketStatusLog;
use App\Services\Audit\AuditLogger;
use App\Support\Kategori;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Rekap PDF bulanan untuk Mabes (PRD bagian 10.2). Disusun dari data sistem; berkas disimpan
 * dengan hash SHA-256. Hanya Operator yang menyusun rekap.
 */
class RekapBulanan
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Rekap bersifat nasional: butuh hak lihat rekap. Pimpinan hanya di tingkat Mabes (PRD R10
     * "sesuai jenjang").
     */
    public static function bolehLihat(Pengguna $pengguna): bool
    {
        return self::hakDiMabes($pengguna, Hak::RekapLihat);
    }

    public static function bolehSusun(Pengguna $pengguna): bool
    {
        return self::hakDiMabes($pengguna, Hak::RekapSusun);
    }

    // Rekap nasional: hak harus datang dari penugasan tingkat Mabes (Super Admin selalu), bukan Operator/Command Center Polda.
    private static function hakDiMabes(Pengguna $pengguna, Hak $hak): bool
    {
        return $pengguna->perananAktif()->contains(fn ($item) => in_array($hak->value, $item->hak, true)
            && ($item->peran === PeranKode::SuperAdmin || $item->cakupan->jenis === 'mabes'));
    }

    public function buat(string $periode, Pengguna $aktor): RekapModel
    {
        if (! self::bolehSusun($aktor)) {
            throw new AuthorizationException('Peran Anda tidak punya hak menyusun rekap bulanan.');
        }

        if (! preg_match('/^(\d{4})-(\d{2})$/', $periode, $bagian) || ! checkdate((int) $bagian[2], 1, (int) $bagian[1])) {
            throw new DomainException('Periode harus ditulis tahun-bulan, misalnya 2026-01, dengan bulan 01 sampai 12.');
        }

        // Batas bulan mengikuti WIB; query memakai UTC.
        $awal = CarbonImmutable::createFromFormat('!Y-m', $periode, 'Asia/Jakarta');

        // Rekap memotret satu bulan penuh, jadi bulan berjalan belum boleh disusun.
        $bulanIni = CarbonImmutable::now('Asia/Jakarta')->startOfMonth();
        if ($awal->greaterThanOrEqualTo($bulanIni)) {
            throw new DomainException('Pilih bulan yang sudah selesai, paling akhir '.$bulanIni->subMonth()->format('Y-m').'.');
        }

        $ringkasan = $this->ringkasan($awal->utc(), $awal->endOfMonth()->utc());
        $html = view('rekap.bulanan', ['periode' => $awal, 'data' => $ringkasan])->render();

        $pdf = Pdf::loadHTML($html)->setPaper('a4')->output();
        // Nama unik per isi: susun ulang atau lingkungan lain yang berbagi penyimpanan tidak menimpa berkas yang dirujuk baris lain.
        $berkas = "rekap/rekap-{$periode}-".substr(hash('sha256', $pdf), 0, 16).'.pdf';
        Storage::disk(config('filesystems.default'))->put($berkas, $pdf);

        return DB::transaction(function () use ($periode, $ringkasan, $berkas, $pdf, $aktor) {
            $rekap = RekapModel::updateOrCreate(
                ['periode' => $periode, 'satuan_id' => null],
                [
                    'berkas_path' => $berkas,
                    'sha256' => hash('sha256', $pdf),
                    'ringkasan' => $ringkasan,
                    'dibuat_oleh' => $aktor->id,
                    'dibuat_pada' => now(),
                ],
            );

            $this->audit->catat($aktor, 'rekap.buat', 'rekap_bulanan', $rekap->id, null, ['periode' => $periode, 'sha256' => $rekap->sha256]);

            return $rekap;
        });
    }

    /** Ringkasan langsung satu bulan WIB, untuk pratinjau sebelum rekap disusun. */
    public function ringkasanBulan(CarbonImmutable $awal): array
    {
        return $this->ringkasan($awal->utc(), $awal->endOfMonth()->utc());
    }

    /**
     * @return array<string, array{positif: int, netral: int, negatif: int}>
     */
    private function sentimenPerPlatform($konten): array
    {
        $hasil = [];
        $konten->select('platform', 'sentimen', DB::raw('count(*) as jumlah'))->groupBy('platform', 'sentimen')->get()
            ->each(function ($baris) use (&$hasil) {
                $hasil[$baris->platform] ??= ['positif' => 0, 'netral' => 0, 'negatif' => 0];
                if (isset($hasil[$baris->platform][$baris->sentimen])) {
                    $hasil[$baris->platform][$baris->sentimen] = (int) $baris->jumlah;
                }
            });

        return $hasil;
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasan(CarbonImmutable $awal, CarbonImmutable $akhir): array
    {
        $isuPerLevel = [];

        foreach (LevelIsu::cases() as $level) {
            // Level hanya untuk data negatif, sama dengan Ringkasan dan Data Sentimen (keputusan 10 Des 2026).
            $isuPerLevel[$level->value] = Isu::query()->negatif()
                ->whereBetween('created_at', [$awal, $akhir])
                ->where('level', $level->value)
                ->count();
        }

        $perKata = Isu::query()
            ->join('kata_kunci', 'kata_kunci.id', '=', 'isu.kata_kunci_id')
            ->whereBetween('isu.created_at', [$awal, $akhir])
            ->select('kata_kunci.kata', 'isu.level', DB::raw('count(*) as jumlah'))
            ->groupBy('kata_kunci.kata', 'isu.level')
            ->orderBy('kata_kunci.kata')
            ->get()
            ->map(fn ($baris) => ['kata' => $baris->kata, 'level' => $baris->level->value, 'jumlah' => (int) $baris->jumlah])
            ->all();

        // Isu tanpa topik dua belas kategori (topik lanjutan, 'umum') tidak masuk internal maupun eksternal.
        $perJenis = ['internal' => 0, 'eksternal' => 0];
        Isu::query()
            ->join('kata_kunci', 'kata_kunci.id', '=', 'isu.kata_kunci_id')
            ->whereBetween('isu.created_at', [$awal, $akhir])
            ->select('kata_kunci.topik', DB::raw('count(*) as jumlah'))
            ->groupBy('kata_kunci.topik')
            ->get()
            ->each(function ($baris) use (&$perJenis) {
                if ($jenis = Kategori::jenis($baris->topik)) {
                    $perJenis[$jenis] += (int) $baris->jumlah;
                }
            });

        $dibuat = Tiket::query()->whereBetween('created_at', [$awal, $akhir])->count();
        $dikirim = TiketStatusLog::query()
            ->where('ke', StatusTiket::Terkirim->value)
            ->whereBetween('waktu', [$awal, $akhir])
            ->distinct('tiket_id')
            ->count('tiket_id');
        $tertangani = Tiket::query()
            ->where('status', StatusTiket::Tertangani->value)
            ->whereBetween('ditutup_pada', [$awal, $akhir])
            ->count();

        // Postingan dihitung menurut waktu masuk sistem, sama dengan Ringkasan.
        $konten = SumberKonten::query()->whereBetween('created_at', [$awal, $akhir]);
        $kontenDenganTayangan = (clone $konten)->where('impresi_tersedia', true);

        $log = PengambilanLog::query()->whereBetween('mulai', [$awal, $akhir]);

        $data = [
            'pengambilan' => [
                'total' => (clone $log)->count(),
                'berhasil' => (clone $log)->where('status', 'berhasil')->count(),
                'sebagian' => (clone $log)->where('status', 'sebagian')->count(),
                'gagal' => (clone $log)->where('status', 'gagal')->count(),
            ],
            'konten_per_platform' => (clone $konten)->select('platform', DB::raw('count(*) as jumlah'))
                ->groupBy('platform')->orderByDesc('jumlah')->pluck('jumlah', 'platform')->map(fn ($n) => (int) $n)->all(),
            'sentimen_per_platform' => $this->sentimenPerPlatform(clone $konten),
            'tiket_terlambat' => $this->tiketTerlambat($awal, $akhir),
            'per_polda' => app(\App\Services\Konfigurasi\ParameterService::class)->padaWaktu($akhir, fn () => $this->perPolda($awal, $akhir)),
            'isu_per_level' => $isuPerLevel,
            'isu_per_kata' => $perKata,
            'isu_per_jenis' => $perJenis,
            'sentimen' => [
                'positif' => (clone $konten)->where('sentimen', 'positif')->count(),
                'netral' => (clone $konten)->where('sentimen', 'netral')->count(),
                'negatif' => (clone $konten)->where('sentimen', 'negatif')->count(),
            ],
            'topik_utama' => (clone $konten)->whereNotNull('topik')->select('topik', DB::raw('count(*) as jumlah'))
                ->groupBy('topik')->orderByDesc('jumlah')->limit(5)->pluck('jumlah', 'topik')->all(),
            'tiket_dibuat' => $dibuat,
            'tiket_dikirim' => $dikirim,
            'tiket_tertangani' => $tertangani,
            'konten_terkumpul' => (clone $konten)->count(),
            'post_bertayangan' => (clone $kontenDenganTayangan)->count(),
            'jumlah_tayangan' => $kontenDenganTayangan->exists() ? (int) (clone $kontenDenganTayangan)->sum('impresi') : null,
            'tayangan_per_sentimen' => (clone $konten)->select(
                'sentimen',
                DB::raw('count(*) as konten'),
                DB::raw('sum(case when impresi_tersedia then 1 else 0 end) as post_bertayangan'),
                DB::raw('sum(case when impresi_tersedia then impresi else 0 end) as tayangan'),
            )
                ->groupBy('sentimen')->get()->keyBy('sentimen')->map(fn ($baris) => [
                    'konten' => (int) $baris->konten,
                    'post_bertayangan' => (int) $baris->post_bertayangan,
                    'tayangan' => (int) $baris->post_bertayangan > 0 ? (int) $baris->tayangan : null,
                ])->all(),
        ];

        // Pembanding: angka pokok bulan sebelumnya (batas bulan WIB).
        $awalLalu = $awal->setTimezone('Asia/Jakarta')->subMonthNoOverflow()->startOfMonth()->utc();
        $kontenLalu = SumberKonten::query()->whereBetween('created_at', [$awalLalu, $awal->subSecond()]);
        $isuLalu = Isu::query()->whereBetween('created_at', [$awalLalu, $awal->subSecond()]);
        $data['bulan_lalu'] = [
            'konten' => (clone $kontenLalu)->count(),
            'negatif' => (clone $kontenLalu)->where('sentimen', 'negatif')->count(),
            'bersentimen' => (clone $kontenLalu)->whereIn('sentimen', ['positif', 'netral', 'negatif'])->count(),
            // Sebanding dengan total isu_per_level bulan ini (data negatif saja).
            'isu' => (clone $isuLalu)->negatif()->count(),
            'kritis' => (clone $isuLalu)->negatif()->where('level', LevelIsu::Kritis->value)->count(),
            'tiket_dibuat' => Tiket::query()->whereBetween('created_at', [$awalLalu, $awal->subSecond()])->count(),
            'tiket_terlambat' => $this->tiketTerlambat($awalLalu, $awal->subSecond()),
        ];

        return $data + ['analisa' => self::analisa($data)];
    }

    /** Tiket yang dibuat pada periode lalu ditutup setelah batas, atau belum selesai padahal batasnya sudah lewat. */
    /**
     * Kinerja per Polda dalam bulan ini: tiket diterima, selesai, terlambat, dan nilai Indeks Kinerja dengan rumus
     * halaman Indeks Kinerja (poin respons + poin penyelesaian tiket yang ditutup + penalti tiket tanpa respons).
     * Tiket ke Polres masuk ke Polda induknya. Polda wilayah pengambilan data selalu tampil walau tanpa tiket.
     *
     * @return list<array{nama: string, diterima: int, selesai: int, terlambat: int, tanpa_respons: int, poin: int}>
     */
    private function perPolda(CarbonImmutable $awal, CarbonImmutable $akhir): array
    {
        $polda = \App\Models\Satuan::query()->where('jenis', 'polda')->get(['id', 'nama', 'kode', 'path']);
        $fokus = app(\App\Services\Konfigurasi\ParameterService::class)->wilayahPengambilan();
        $baris = [];
        foreach ($polda as $p) {
            $baris[$p->id] = ['nama' => $p->nama, 'fokus' => $fokus === null || in_array($p->kode, $fokus, true),
                'diterima' => 0, 'selesai' => 0, 'terlambat' => 0, 'tanpa_respons' => 0, 'poin' => 0];
        }
        $poldaDari = function (?string $path) use ($polda): ?int {
            return $polda->first(fn ($p) => $path !== null && $p->path !== '' && str_starts_with($path, $p->path))?->id;
        };
        $ditugaskan = DB::raw("coalesce(tiket.dialihkan_pada, (select min(waktu) from tiket_status_log where tiket_id = tiket.id and ke = 'terkirim'), tiket.created_at)");
        $batasPenalti = now()->utc()->subSeconds(\App\Services\Tiket\PoinRespons::batasPenaltiDetik());
        $penalti = (int) app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_di_atas_tiga_jam');

        $tiket = Tiket::query()->join('satuan', 'satuan.id', '=', 'tiket.satuan_tujuan_id')
            ->whereNotIn('tiket.status', [StatusTiket::Baru->value])
            ->where(fn ($q) => $q->whereBetween($ditugaskan, [$awal, $akhir])->orWhereBetween('tiket.ditutup_pada', [$awal, $akhir]))
            ->select('tiket.id', 'tiket.status', 'tiket.ditutup_pada', 'tiket.sla_batas_at', 'tiket.sla_sisa_detik', 'tiket.poin_respons', 'tiket.poin_penyelesaian', 'satuan.path')
            ->selectRaw($ditugaskan->getValue(DB::connection()->getQueryGrammar()).' as ditugaskan_pada')
            ->withExists('bukti')->get();

        foreach ($tiket as $t) {
            $id = $poldaDari($t->path);
            if ($id === null) {
                continue;
            }
            $mulai = CarbonImmutable::parse($t->ditugaskan_pada, 'UTC');
            $ditutup = $t->ditutup_pada ? CarbonImmutable::parse($t->ditutup_pada) : null;
            $selesai = $t->status === StatusTiket::Tertangani && $ditutup && $ditutup->between($awal, $akhir);
            if ($mulai->between($awal, $akhir)) {
                $baris[$id]['diterima']++;
                $baris[$id]['terlambat'] += $t->lewatBatas() ? 1 : 0;
                // Sama dengan halaman Indeks Kinerja: tiket berjalan tanpa bukti melewati batas penalti.
                if (! $t->status->selesai() && ! $t->bukti_exists && $mulai->lte($batasPenalti)) {
                    $baris[$id]['tanpa_respons']++;
                    $baris[$id]['poin'] += $penalti;
                }
            }
            if ($selesai) {
                $baris[$id]['selesai']++;
            }
            if ($ditutup && $ditutup->between($awal, $akhir) && $t->poin_respons !== null) {
                $baris[$id]['poin'] += (int) $t->poin_respons + (int) $t->poin_penyelesaian;
            }
        }

        return collect($baris)
            ->filter(fn (array $b) => $b['fokus'] || $b['diterima'] + $b['selesai'] > 0)
            ->sortBy(fn (array $b) => [$b['diterima'] + $b['selesai'] > 0 ? 0 : 1, -$b['poin'], $b['nama']])
            ->map(fn (array $b) => collect($b)->except('fokus')->all())
            ->values()->all();
    }

    private function tiketTerlambat(CarbonImmutable $awal, CarbonImmutable $akhir): int
    {
        // Respon yang dijeda tidak punya batas: terlambat bila sisa waktunya sudah negatif saat dijeda.
        return Tiket::query()->whereBetween('created_at', [$awal, $akhir])
            ->where(fn ($q) => $q->where('sla_sisa_detik', '<', 0)->orWhere(fn ($q) => $q->whereNotNull('sla_batas_at')
                ->where(fn ($q) => $q->whereColumn('ditutup_pada', '>', 'sla_batas_at')
                    ->orWhere(fn ($q) => $q->whereNull('ditutup_pada')->where('sla_batas_at', '<', now()))->whereNotIn('status', [StatusTiket::Tertangani->value]))))
            ->count();
    }

    /**
     * Analisa singkat berbahasa awam dari angka rekap, untuk bagian akhir laporan bulanan.
     *
     * @param  array<string, mixed>  $d
     * @return list<string>
     */
    public static function analisa(array $d): array
    {
        $n = fn ($x) => number_format((int) $x, 0, ',', '.');
        $persen = fn ($a, $b) => $b > 0 ? (int) round($a / $b * 100) : 0;
        $kalimat = [];

        $ambil = $d['pengambilan'] ?? null;
        $konten = (int) ($d['konten_terkumpul'] ?? 0);
        if ($ambil && $ambil['total'] > 0) {
            $kalimat[] = 'SAS menjalankan '.$n($ambil['total']).' kali pengambilan data dan mengumpulkan '.$n($konten).' postingan. '
                .$persen($ambil['berhasil'], $ambil['total']).'% pengambilan berhasil penuh'
                .($ambil['gagal'] > 0 ? ', '.$n($ambil['gagal']).' kali gagal.' : '.');
        } elseif ($konten > 0) {
            $kalimat[] = 'SAS mengumpulkan '.$n($konten).' postingan.';
        }

        $platform = $d['konten_per_platform'] ?? [];
        if ($platform !== [] && $konten > 0) {
            $nama = array_key_first($platform);
            $kalimat[] = 'Postingan terbanyak berasal dari '.\App\Enums\Platform::label($nama).' ('.$persen($platform[$nama], $konten).'%).';
        }

        $sentimen = $d['sentimen'] ?? [];
        $totalSentimen = array_sum($sentimen);
        if ($totalSentimen > 0) {
            $neg = $persen($sentimen['negatif'] ?? 0, $totalSentimen);
            $kalimat[] = $neg.'% postingan bernada negatif'.($neg >= 30 ? ', cukup tinggi dan perlu perhatian pimpinan.' : '.');
        }

        $level = $d['isu_per_level'] ?? [];
        $totalIsu = array_sum($level);
        if ($totalIsu > 0) {
            $kata = collect($d['isu_per_kata'] ?? [])->groupBy('kata')->map->sum('jumlah')->sortDesc();
            $kalimat[] = 'Tercatat '.$n($totalIsu).' data, '.$n($level['kritis'] ?? 0).' di antaranya Kritis dan '.$n($level['tinggi'] ?? 0).' Tinggi'
                .($kata->isNotEmpty() ? '. Kata kunci yang paling sering memicu data adalah "'.$kata->keys()->first().'".' : '.');
        }

        $jenis = $d['isu_per_jenis'] ?? null;
        $totalJenis = $jenis ? (int) $jenis['internal'] + (int) $jenis['eksternal'] : 0;
        if ($totalJenis > 0) {
            $kalimat[] = 'Data internal '.$n($jenis['internal']).' ('.$persen($jenis['internal'], $totalJenis).'%) dan eksternal '
                .$n($jenis['eksternal']).' ('.$persen($jenis['eksternal'], $totalJenis).'%).';
        }

        $dibuat = (int) ($d['tiket_dibuat'] ?? 0);
        if ($dibuat > 0) {
            $terlambat = (int) ($d['tiket_terlambat'] ?? 0);
            $kalimat[] = 'Dari '.$n($dibuat).' tiket yang dibuat, '.$n($d['tiket_tertangani'] ?? 0).' tertangani'
                .($terlambat > 0 ? ' dan '.$n($terlambat).' terlambat penanganan.' : '. Belum ada yang terlambat penanganan.');
        } elseif ($totalIsu > 0) {
            $kalimat[] = 'Belum ada tiket yang dibuat dari data bulan ini.';
        }

        $aktif = collect($d['per_polda'] ?? [])->filter(fn (array $p) => $p['diterima'] + $p['selesai'] > 0)->sortByDesc('poin')->values();
        if ($aktif->isNotEmpty()) {
            $tanda = fn (int $poin) => ($poin > 0 ? '+' : '').$n($poin);
            $kalimat[] = $aktif->count() === 1
                ? $aktif[0]['nama'].' menerima '.$n($aktif[0]['diterima']).' tiket dengan nilai Indeks Kinerja '.$tanda($aktif[0]['poin']).'.'
                : 'Nilai Indeks Kinerja tertinggi '.$aktif->first()['nama'].' ('.$tanda($aktif->first()['poin']).'), terendah '.$aktif->last()['nama'].' ('.$tanda($aktif->last()['poin']).').';
        }

        $lalu = $d['bulan_lalu'] ?? null;
        if ($lalu && $lalu['konten'] + $lalu['isu'] + $lalu['tiket_dibuat'] > 0) {
            // "naik 25% (120 → 150)"; dari nol ditulis "dari 0 menjadi 5" karena persen tidak bermakna.
            $ubah = function (string $nama, int $lama, int $kini) use ($n): string {
                if ($lama === $kini) {
                    return $nama.' tetap '.$n($kini);
                }
                if ($lama === 0) {
                    return $nama.' dari 0 menjadi '.$n($kini);
                }

                return $nama.' '.($kini > $lama ? 'naik' : 'turun').' '.(int) round(abs($kini - $lama) / $lama * 100).'% ('.$n($lama).' menjadi '.$n($kini).')';
            };
            $bagian = [
                $ubah('postingan terpantau', $lalu['konten'], $konten),
                $ubah('data', $lalu['isu'], $totalIsu),
                $ubah('data Kritis', $lalu['kritis'], (int) ($level['kritis'] ?? 0)),
                $ubah('tiket terlambat', $lalu['tiket_terlambat'], (int) ($d['tiket_terlambat'] ?? 0)),
            ];
            if ($lalu['bersentimen'] > 0 && $totalSentimen > 0) {
                $bagian[] = 'porsi postingan negatif dari '.$persen($lalu['negatif'], $lalu['bersentimen']).'% menjadi '.$persen($sentimen['negatif'] ?? 0, $totalSentimen).'%';
            }
            $kalimat[] = 'Dibanding bulan lalu: '.implode('; ', $bagian).'.';
        } elseif ($lalu && $kalimat !== []) {
            $kalimat[] = 'Belum ada data bulan lalu untuk dibandingkan.';
        }

        return $kalimat === [] ? ['Belum ada data pada periode ini.'] : $kalimat;
    }
}
