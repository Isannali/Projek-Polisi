<?php

namespace App\Services\Dashboard;

use App\Enums\Hak;
use App\Enums\LevelIsu;
use App\Enums\PeranKode;
use App\Enums\Platform;
use App\Enums\StatusTiket;
use App\Enums\StatusVerifikasi;
use App\Models\Isu;
use App\Models\Kejadian;
use App\Models\Mention;
use App\Models\Satuan;
use App\Models\Pengguna;
use App\Models\SumberKonten;
use App\Services\Wilayah\CakupanTiket;
use Illuminate\Support\Facades\DB;

/**
 * Angka dashboard (PRD bagian 10.1). Command Center melihat semua wilayah.
 * Dashboard Problem Solving hanya memuat wilayah satuan pengguna (lewat CakupanTiket).
 */
class DashboardService
{
    public function __construct(private readonly CakupanTiket $cakupan) {}

    /**
     * `$ringan` melewati muatan yang tidak dipakai halaman /ringkasan: entitas, daftar tiket aktif, antrean operator.
     *
     * `$rentang` = [mulai, akhir] (opsional): alert per level/verifikasi dan tiket dibatasi pada yang dibuat dalam rentang itu, analitik pada postingan yang diambil dalam rentang itu; tanpa itu, semua waktu.
     *
     * @param  array{0: \Carbon\CarbonInterface, 1: \Carbon\CarbonInterface}|null  $rentang
     * @return array<string, mixed>
     */
    public function ringkas(Pengguna $pengguna, bool $ringan = false, ?array $rentang = null): array
    {
        $isu = $this->cakupan->isu($pengguna);
        $tiket = $this->cakupan->tiket($pengguna);
        $utc = $rentang ? [$rentang[0]->copy()->utc(), $rentang[1]->copy()->utc()] : null;
        $isuPeriode = $utc ? (clone $isu)->whereBetween('isu.created_at', $utc) : $isu;
        $tiketPeriode = $utc ? (clone $tiket)->whereBetween('tiket.created_at', $utc) : $tiket;

        return [
            'early_warning' => [
                'per_level' => $this->hitungPer((clone $isuPeriode)->negatif(), 'level', LevelIsu::cases()),
                'per_status_verifikasi' => $this->hitungPer((clone $isuPeriode), 'status_verifikasi', StatusVerifikasi::cases()),
                'lonjakan' => (clone $isu)->whereNotNull('anomali_pada')->count(),
                'antrean_operator' => ! $ringan && $pengguna->punyaHak(Hak::IsuVerifikasi)
                    ? app(\App\Services\Isu\IsuService::class)->antrean(clone $isu)->count()
                    : null,
            ],
            'analitik' => $this->analitik(clone $isu, $ringan, $rentang),
            'tiket' => $this->ringkasTiket(clone $tiketPeriode),
            'tiket_aktif' => $ringan ? [] : (clone $tiket)
                ->whereNotIn('status', StatusTiket::nilaiSelesai())
                ->with('satuanTujuan:id,nama,kode')
                ->orderBy('sla_batas_at')
                ->limit(10)
                ->get(['id', 'nomor', 'status', 'satuan_tujuan_id', 'sla_batas_at', 'ringkasan']),
        ];
    }

    /**
     * Analitik percakapan (PRD 10.1): sentimen, topik utama, entitas teratas, dan tren volume 7 hari.
     * Dibatasi pada konten yang terkait isu dalam cakupan pengguna.
     *
     * @return array<string, mixed>
     */
    private function analitik($isu, bool $ringan = false, ?array $rentang = null): array
    {
        $sumber = $this->sumber($isu)->when($rentang, fn ($q) => $q->whereBetween('created_at', [$rentang[0]->copy()->utc(), $rentang[1]->copy()->utc()]));

        $sentimen = (clone $sumber)->select('sentimen', DB::raw('count(*) as jumlah'))->groupBy('sentimen')->pluck('jumlah', 'sentimen');

        $topik = (clone $sumber)->select('topik', DB::raw('count(*) as jumlah'))->whereNotNull('topik')
            ->groupBy('topik')->orderByDesc('jumlah')->limit(5)->pluck('jumlah', 'topik');

        $entitas = [];
        $ringan || (clone $sumber)->whereNotNull('entitas')->limit(5000)->get(['entitas'])->each(function (SumberKonten $konten) use (&$entitas) {
            foreach (array_merge($konten->entitas['organisasi'] ?? [], $konten->entitas['lokasi'] ?? []) as $nama) {
                $entitas[$nama] = ($entitas[$nama] ?? 0) + 1;
            }
        });
        arsort($entitas);

        return [
            'sentimen' => [
                'positif' => (int) ($sentimen['positif'] ?? 0),
                'netral' => (int) ($sentimen['netral'] ?? 0),
                'negatif' => (int) ($sentimen['negatif'] ?? 0),
            ],
            'topik_utama' => $topik->all(),
            'entitas_teratas' => array_slice($entitas, 0, 5, true),
            'tren_7_hari' => $this->tren($sumber, $rentang),
        ];
    }

    /** Jumlah tiket per status dalam cakupan pengguna (tanpa analitik lain). @return array<string, int> */
    public function perStatusTiket(Pengguna $pengguna): array
    {
        return $this->hitungPer($this->cakupan->tiket($pengguna), 'status', StatusTiket::cases());
    }

    /**
     * Jumlah postingan pada topik-topik tertentu (kode dari trenPerTopik) yang diambil dalam periode; satu postingan dihitung sekali per topik,
     * sama seperti `total` di trenPerTopik.
     *
     * @param  list<string>  $kode
     */
    public function postinganTopik(Pengguna $pengguna, array $kode, \Carbon\CarbonInterface $mulai, \Carbon\CarbonInterface $akhir): int
    {
        if ($kode === []) {
            return 0;
        }
        $satuan = $this->tentangPolri($this->dasarTopik($this->cakupan->isu($pengguna)))
            ->whereBetween('sumber_konten.created_at', [$mulai->copy()->utc(), $akhir->copy()->utc()])
            ->whereRaw(self::KUNCI_TOPIK.' in ('.implode(',', array_fill(0, count($kode), '?')).')', $kode)->distinct()
            ->selectRaw(self::KUNCI_TOPIK.' as kunci, sumber_konten.id as sid');

        return DB::query()->fromSub($satuan, 'p')->count();
    }

    /**
     * Data potensi viral dalam cakupan: alert berlevel Rendah atau Sedang dengan postingan yang ditandai Autonomus perlu ditangani Polri
     * (sumber_konten.perlu_polri, 9 Des 2026), belum viral, dan, menurut PotensiViral,
     * lajunya sejak terbit diperkirakan mencapai batas viral dalam config('ews.pantau.proyeksi_jam') jam (postingan terbit dalam periode),
     * atau ditandai naik cepat oleh Pantau viral dalam periode. Level dibaca saat ini, jadi alert yang naik ke Tinggi/Kritis langsung keluar.
     * Viral = interaksi mencapai ambang Tinggi atau tayangan di atas batas Kritis, sama dengan Laporan pagi.
     * Skor data = persen perkiraan tertinggi di antara postingannya; jam_viral = perkiraan tercepat sampai viral. Urutan: jam_viral, skor, jumlah postingan, lalu yang terbaru.
     *
     * @return array{jumlah: int, batas: array{interaksi: int, tayangan: int}, daftar: list<array{kode: string, label: string, tautan: string, naik: int, skor: float, jam_viral: ?float, terakhir: ?\Carbon\CarbonInterface, interaksi: int, level: ?LevelIsu}>, pantau: ?array{dipantau: int, perlu_polri: int, naik_cepat: int, jam_viral: ?float}} pantau hanya terisi bila daftar kosong.
     */
    public function topikPotensiViral(Pengguna $pengguna, \Carbon\CarbonInterface $mulai, \Carbon\CarbonInterface $akhir, int $batas = 3): array
    {
        $interaksi = (int) app(\App\Services\Ews\SkorEws::class)->ambangAktif()['tinggi'];
        $tayangan = (int) app(\App\Services\Konfigurasi\ParameterService::class)->nilai('kritis_tayangan');
        $batasViral = ['interaksi' => $interaksi, 'tayangan' => $tayangan];
        $rentang = [$mulai->copy()->utc(), $akhir->copy()->utc()];
        // Saringan kasar di basis data: perkiraan hanya bisa sampai batas bila angka sekarang × (1 + jam proyeksi) sudah sampai (umur ≥ 1 jam).
        $kali = 1 + (int) config('ews.pantau.proyeksi_jam');

        $naik = DB::table('metrik_postingan')->where('lonjakan', true)->whereBetween('diambil_pada', $rentang)
            ->groupBy('sumber_konten_id')->selectRaw('sumber_konten_id, max(diambil_pada) as naik_pada');
        $postingan = $this->dasarTopik($this->cakupan->isu($pengguna))
            ->leftJoinSub($naik, 'n', 'n.sumber_konten_id', '=', 'sumber_konten.id')
            ->whereIn('isu.level', [LevelIsu::Rendah->value, LevelIsu::Sedang->value])
            ->where('sumber_konten.perlu_polri', true)
            ->whereRaw('coalesce(sumber_konten.engagement, 0) < ?', [$interaksi])
            ->where(fn ($q) => $q->where('sumber_konten.impresi_tersedia', false)->orWhereRaw('coalesce(sumber_konten.impresi, 0) <= ?', [$tayangan]))
            ->where(fn ($q) => $q->whereNotNull('n.naik_pada')->orWhere(fn ($q) => $q->whereBetween('sumber_konten.created_at', $rentang)
                ->where(fn ($q) => $q->whereRaw('coalesce(sumber_konten.engagement, 0) * ? >= ?', [$kali, $interaksi])
                    ->orWhere(fn ($q) => $q->where('sumber_konten.impresi_tersedia', true)->whereRaw('coalesce(sumber_konten.impresi, 0) * ? > ?', [$kali, $tayangan])))))
            ->distinct()
            ->get(['isu.id as isu_id', 'sumber_konten.id as sid', 'sumber_konten.engagement as eng', 'sumber_konten.impresi as imp',
                'sumber_konten.impresi_tersedia as ada_imp', 'sumber_konten.diambil_pada as terbit', 'n.naik_pada']);

        $sekarang = now();
        $data = $postingan->map(function ($p) use ($sekarang, $interaksi, $tayangan) {
            $h = \App\Services\Ews\PotensiViral::hitung((int) $p->eng, $p->ada_imp ? (int) $p->imp : null, \Illuminate\Support\Carbon::parse($p->terbit, 'UTC'), $sekarang, $interaksi, $tayangan);

            return $h + ['isu_id' => (int) $p->isu_id, 'eng' => (int) $p->eng, 'naik_pada' => $p->naik_pada, 'lolos' => $p->naik_pada !== null || $h['persen'] >= 100];
        })->where('lolos', true)->groupBy('isu_id')->map(fn ($ps, $id) => [
            'isu_id' => $id, 'naik' => $ps->count(), 'skor' => $ps->max('persen'), 'interaksi' => $ps->max('eng'),
            'jam_viral' => $ps->whereNotNull('jam_viral')->min('jam_viral'), 'terakhir' => $ps->max('naik_pada'),
        // Urutan = yang tampil di kartu: paling cepat viral dulu; tanpa perkiraan waktu (interaksi dan tayangan 0) paling belakang.
        ])->sortBy(fn ($b) => [$b['jam_viral'] === null, $b['jam_viral'], -$b['skor'], -$b['naik'], -$b['isu_id']])->values();
        if ($data->isEmpty()) {
            return ['jumlah' => 0, 'batas' => $batasViral, 'daftar' => [], 'pantau' => $this->pantauPotensiViral($pengguna, $rentang, $interaksi, $tayangan)];
        }

        $teratas = $data->take($batas);
        $isu = Isu::whereKey($teratas->pluck('isu_id'))->get()->keyBy('id');

        return ['jumlah' => $data->count(), 'batas' => $batasViral, 'daftar' => $teratas->map(fn ($b) => ['kode' => 'i'.$b['isu_id'], 'label' => $isu[$b['isu_id']]->judul(),
            'tautan' => '/alarm?id='.$b['isu_id'], 'naik' => $b['naik'], 'skor' => $b['skor'], 'jam_viral' => $b['jam_viral'],
            'terakhir' => $b['terakhir'] === null ? null : \Illuminate\Support\Carbon::parse($b['terakhir'], 'UTC'),
            'interaksi' => $b['interaksi'], 'level' => $isu[$b['isu_id']]->level])->all(), 'pantau' => null];
    }

    /**
     * Angka untuk kartu Data Potensi Viral yang kosong: postingan level Rendah/Sedang yang belum viral, terambil atau ditandai naik cepat
     * dalam periode (dipantau), yang dinilai perlu ditangani Polri, yang ditandai naik cepat, dan perkiraan jam tercepat sampai viral
     * (rumus PotensiViral) di antara yang perlu ditangani Polri. Yang belum dinilai Autonomus tidak disebut: kartu membacanya seolah Autonomus mati.
     *
     * @param  array{0: \Carbon\CarbonInterface, 1: \Carbon\CarbonInterface}  $rentang
     * @return array{dipantau: int, perlu_polri: int, naik_cepat: int, jam_viral: ?float}
     */
    private function pantauPotensiViral(Pengguna $pengguna, array $rentang, int $interaksi, int $tayangan): array
    {
        $naik = DB::table('metrik_postingan')->where('lonjakan', true)->whereBetween('diambil_pada', $rentang)->distinct()->pluck('sumber_konten_id')->flip();
        $postingan = $this->dasarTopik($this->cakupan->isu($pengguna))
            ->whereIn('isu.level', [LevelIsu::Rendah->value, LevelIsu::Sedang->value])
            ->whereRaw('coalesce(sumber_konten.engagement, 0) < ?', [$interaksi])
            ->where(fn ($q) => $q->where('sumber_konten.impresi_tersedia', false)->orWhereRaw('coalesce(sumber_konten.impresi, 0) <= ?', [$tayangan]))
            ->where(fn ($q) => $q->whereBetween('sumber_konten.created_at', $rentang)->orWhereIn('sumber_konten.id', $naik->keys()))
            ->distinct()
            ->get(['sumber_konten.id', 'sumber_konten.perlu_polri', 'sumber_konten.engagement', 'sumber_konten.impresi', 'sumber_konten.impresi_tersedia', 'sumber_konten.diambil_pada']);
        $polri = $postingan->filter(fn ($p) => $p->perlu_polri !== null && (bool) $p->perlu_polri);
        $sekarang = now();

        return [
            'dipantau' => $postingan->count(),
            'perlu_polri' => $polri->count(),
            'naik_cepat' => $postingan->filter(fn ($p) => $naik->has($p->id))->count(),
            'jam_viral' => $polri->map(fn ($p) => \App\Services\Ews\PotensiViral::hitung((int) $p->engagement, $p->impresi_tersedia ? (int) $p->impresi : null,
                \Illuminate\Support\Carbon::parse($p->diambil_pada, 'UTC'), $sekarang, $interaksi, $tayangan)['jam_viral'])->filter(fn ($j) => $j !== null)->min(),
        ];
    }

    /** Volume postingan 7 hari terakhir per tanggal WIB, untuk isu dalam cakupan pengguna. @return array<string, int> */
    public function tren7Hari(Pengguna $pengguna): array
    {
        return $this->tren($this->sumber($this->cakupan->isu($pengguna)));
    }

    /**
     * Topik berita terpanas dalam cakupan pengguna, dari postingan yang menyangkut Polri (tentangPolri) dalam periode (bawaan 7 hari terakhir; Ringkasan mengirim periode filternya).
     * Satu topik = satu topik besar (gabungan kasus yang serupa atau sewilayah), atau satu Kejadian, atau satu alert bila belum bergabung.
     * Urutan: postingan berbeda dalam periode, lalu engagement dalam periode, lalu postingan terbaru. total, kasus, level, dan berita
     * dihitung dalam periode; hari (grafik tren) tetap 7 hari terakhir; hari_ini = postingan hari ini (WIB).
     * kode = 't{id topik besar}', 'k{id kejadian}', atau 'i{id alert}'; label = judul topik besar, kasus, atau alert; tautan = alert utama.
     * kasus (hanya topik besar) = kasus dalam cakupan, terbanyak dulu.
     *
     * @return list<array{kode: string, label: string, judul: string, tautan: string, total: int, hari_ini: int, hari: array<string, int>, level_hari: array<string, ?string>, level: ?LevelIsu, per_level: array<string, int>, kasus: list<array{judul: string, total: int, level: ?LevelIsu, tautan: string}>, berita: list<array<string, mixed>>}>
     */
    public function trenPerTopik(Pengguna $pengguna, int $batas = 5, ?\Carbon\CarbonInterface $mulai = null, ?\Carbon\CarbonInterface $akhir = null): array
    {
        $isu = $this->cakupan->isu($pengguna);
        $rentang = [($mulai ?? now('Asia/Jakarta')->subDays(6)->startOfDay())->copy()->utc(), ($akhir ?? now('Asia/Jakarta')->endOfDay())->copy()->utc()];
        $hariIni = now('Asia/Jakarta')->startOfDay()->utc();

        // Satu baris per postingan per topik, supaya postingan yang dipakai dua alert sekasus dihitung sekali (juga engagement-nya).
        $postingan = $this->tentangPolri($this->dasarTopik($isu))->whereBetween('sumber_konten.created_at', $rentang)->distinct()
            ->selectRaw(self::KUNCI_TOPIK.' as kunci, sumber_konten.id as sid, sumber_konten.diambil_pada as waktu, sumber_konten.created_at as masuk, coalesce(sumber_konten.engagement, 0) as eng');
        // hari_ini menurut waktu masuk sistem; terakhir (urutan) tetap waktu terbit.
        $daftar = DB::query()->fromSub($postingan, 'p')->groupBy('kunci')
            ->selectRaw('kunci, count(*) as total, sum(case when masuk >= ? then 1 else 0 end) as hari_ini, sum(eng) as eng, max(waktu) as terakhir', [$hariIni])
            ->orderByDesc('total')->orderByDesc('eng')->orderByDesc('terakhir')->orderByDesc('kunci')->limit($batas)->get();
        if ($daftar->isEmpty()) {
            return [];
        }

        $semua = $this->alertPerKunci($isu, $daftar->pluck('kunci')->all());
        $idKasus = $semua->flatten(1)->filter(fn (Isu $i) => $i->kejadian?->topik_besar_id !== null)->pluck('kejadian_id')->unique()->all();
        $perKasus = $idKasus === [] ? collect() : $this->tentangPolri($this->dasarTopik($isu))->whereBetween('sumber_konten.created_at', $rentang)->whereIn('isu.kejadian_id', $idKasus)
            ->groupBy('isu.kejadian_id')->selectRaw('isu.kejadian_id as kid, count(distinct sumber_konten.id) as total')->pluck('total', 'kid');

        $hasil = [];
        foreach ($daftar as $b) {
            $alertTopik = $semua[$b->kunci];
            $utama = $this->alertUtama($alertTopik);
            $idAlert = $this->tentangPolri(DB::table('mention')->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id'))
                ->whereIn('mention.isu_id', $alertTopik->pluck('id'))->whereBetween('sumber_konten.created_at', $rentang)->distinct()->pluck('mention.isu_id');
            $alert = DB::table('isu')->whereIn('id', $idAlert)->get(['id', 'level', 'created_at']);
            $semuaSumber = $this->tentangPolri($this->sumber(Isu::query()->whereKey($alertTopik->pluck('id'))->select('isu.id')));
            $sumber = (clone $semuaSumber)->whereBetween('created_at', $rentang);
            $perLevel = $alert->countBy('level');
            // Grafik tren tetap 7 hari terakhir (tren() memotong sendiri), apa pun periodenya.
            $hari = $this->tren($semuaSumber);
            $level = null;
            $urut = [];
            foreach (array_reverse(LevelIsu::cases()) as $l) {
                $urut[$l->value] = (int) ($perLevel[$l->value] ?? 0);
                if ($level === null && $urut[$l->value] > 0) {
                    $level = $l;
                }
            }

            $kasus = [];
            if (str_starts_with($b->kunci, 't')) {
                foreach ($alertTopik->groupBy('kejadian_id') as $kid => $alertKasus) {
                    if ((int) ($perKasus[$kid] ?? 0) === 0) {
                        continue;
                    }
                    $utamaKasus = $this->alertUtama($alertKasus);
                    $kasus[] = ['kode' => 'k'.$kid, 'judul' => $utamaKasus->judul(), 'total' => (int) $perKasus[$kid],
                        // Level tertinggi alert kasus yang postingannya masuk periode, aturan yang sama dengan level baris topik dan ringkasanTopik.
                        'level' => $alertKasus->whereIn('id', $idAlert)->sortByDesc(fn (Isu $i) => $i->level->urutan())->first()?->level, 'tautan' => '/alarm?id='.$utamaKasus->id];
                }
                usort($kasus, fn ($x, $y) => $y['total'] <=> $x['total']);
            }

            $hasil[] = [
                'kode' => $b->kunci,
                'label' => $this->labelTopik($utama),
                'judul' => $utama->judul(),
                'tautan' => '/alarm?id='.$utama->id,
                'total' => (int) $b->total,
                'hari_ini' => (int) $b->hari_ini,
                'hari' => $hari,
                'level_hari' => $this->levelPerHari($alert, $idAlert, array_keys($hari)),
                'level' => $level,
                'per_level' => $urut,
                'kasus' => $kasus,
                'berita' => (clone $sumber)->orderByRaw('engagement is null')->orderByDesc('engagement')->orderByDesc('diambil_pada')
                    ->limit(3)->get()->map(fn (SumberKonten $k) => [
                        'teks' => \Illuminate\Support\Str::limit((string) $k->teks, 140), 'tautan' => $k->tautanPublik(),
                        'platform' => $k->platform, 'engagement' => (int) $k->engagement,
                    ])->all(),
            ];
        }

        return $hasil;
    }

    /**
     * Ringkasan satu baris daftar topik teramai (topik besar "t…" atau kasus "k…") pada periode, dalam cakupan pengguna: postingan
     * yang sama dengan angka di baris itu (sekali per postingan, paling ramai dulu), level tertinggi alert yang postingannya masuk periode,
     * jumlah kasus, dan alert utama untuk "Lanjut penanganan". Null bila tidak ada alert dalam cakupan.
     *
     * @return ?array{label: string, level: ?LevelIsu, kasus: int, utama: Isu, konten: \Illuminate\Support\Collection<int, SumberKonten>}
     */
    public function ringkasanTopik(Pengguna $pengguna, string $kode, \Carbon\CarbonInterface $mulai, \Carbon\CarbonInterface $akhir): ?array
    {
        // flatten: kasus di dalam topik besar dikelompokkan alertPerKunci di bawah kunci "t…", bukan "k…".
        $alert = $this->alertPerKunci($this->cakupan->isu($pengguna), [$kode])->flatten(1);
        if ($alert->isEmpty()) {
            return null;
        }
        $utama = $this->alertUtama($alert);
        $konten = $this->tentangPolri($this->sumber(Isu::query()->whereKey($alert->pluck('id'))->select('isu.id')))
            ->whereBetween('created_at', [$mulai->copy()->utc(), $akhir->copy()->utc()])
            // shortcut: semua postingan periode dimuat untuk angka dan 10 teratas; pindah ke hitungan SQL bila satu topik melewati ribuan postingan.
            ->orderByRaw('engagement is null')->orderByDesc('engagement')->orderByDesc('diambil_pada')->get();
        $aktif = $alert->whereIn('id', Mention::query()->whereIn('isu_id', $alert->pluck('id'))->whereIn('sumber_konten_id', $konten->pluck('id'))->distinct()->pluck('isu_id'));

        return [
            'label' => str_starts_with($kode, 't') ? $this->labelTopik($utama) : $utama->judul(),
            'level' => $aktif->sortByDesc(fn (Isu $i) => $i->level->urutan())->first()?->level,
            'kasus' => $aktif->pluck('kejadian_id')->filter()->unique()->count(),
            'utama' => $utama,
            'konten' => $konten,
        ];
    }

    /** Kunci topik: topik besar, kasus, atau alert tunggal; teks supaya tiga jenis id tidak bertabrakan. */

    private const KUNCI_TOPIK = "coalesce('t' || kejadian.topik_besar_id, 'k' || isu.kejadian_id, 'i' || isu.id)";

    /** Postingan (lewat mention) pada alert dalam cakupan, dengan kasusnya (left join) untuk kunci topik. */
    private function dasarTopik($isu)
    {
        return DB::table('mention')->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id')
            ->join('isu', 'isu.id', '=', 'mention.isu_id')->leftJoin('kejadian', 'kejadian.id', '=', 'isu.kejadian_id')
            ->whereIn('mention.isu_id', (clone $isu)->select('isu.id'));
    }

    /**
     * Hanya postingan yang menyangkut Polri, untuk Topik teramai: buang yang dinilai sentimen "lain" (tidak membahas Polri sama sekali,
     * mis. hiburan atau berita pejabat lain) kecuali Autonomus menandainya perlu ditangani Polri (mis. kejahatan tanpa menyebut polisi).
     * Yang belum dinilai (sentimen kosong) tetap dihitung.
     */
    private function tentangPolri($kueri)
    {
        return $kueri->where(fn ($q) => $q->whereNull('sumber_konten.sentimen')->orWhere('sumber_konten.sentimen', '!=', 'lain')
            ->orWhere('sumber_konten.perlu_polri', true));
    }

    /**
     * Alert dalam cakupan untuk kunci-kunci topik, dikelompokkan per kunci.
     *
     * @param  list<string>  $kunci
     * @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, Isu>>
     */
    private function alertPerKunci($isu, array $kunci)
    {
        $id = fn (string $awal) => collect($kunci)->filter(fn ($k) => str_starts_with($k, $awal))->map(fn ($k) => (int) substr($k, 1))->all();

        return (clone $isu)->with('kejadian:id,judul,label,topik_besar_id', 'kejadian.topikBesar:id,judul')
            ->withExists(['sumber as ada_negatif' => fn ($s) => $s->where('sumber_konten.sentimen', 'negatif')])
            ->where(fn ($w) => $w->whereIn('isu.kejadian_id', Kejadian::query()->whereIn('topik_besar_id', $id('t'))->select('id'))
                ->orWhereIn('isu.kejadian_id', $id('k'))->orWhereIn('isu.id', $id('i')))
            ->get()->groupBy(fn (Isu $i) => $i->kejadian?->topik_besar_id ? 't'.$i->kejadian->topik_besar_id : ($i->kejadian_id ? 'k'.$i->kejadian_id : 'i'.$i->id));
    }

    /** Alert utama: yang negatif dulu (aturan klien 7 Des 2026), lalu level tertinggi, skor, dan id terbesar (sama dengan kartu Topik). */
    private function alertUtama($alert): Isu
    {
        return $alert->sortByDesc(fn (Isu $i) => [(int) $i->negatif(), $i->level->urutan(), $i->skor, $i->id])->first();
    }

    /** Nama topik: judul topik besar, kalau tidak ada judul kasus, kalau tidak ada judul alert. */
    private function labelTopik(Isu $utama): string
    {
        return $utama->kejadian?->topikBesar?->judul ?: $utama->judul();
    }

    /** Jumlah postingan bersentimen negatif dan seluruhnya pada rentang (pembanding periode sebelumnya). @return array{negatif: int, total: int} */
    public function jumlahNegatif(Pengguna $pengguna, \Carbon\CarbonInterface $mulai, \Carbon\CarbonInterface $akhir): array
    {
        $hitung = $this->dasarTopik($this->cakupan->isu($pengguna))
            ->whereBetween('sumber_konten.created_at', [$mulai->copy()->utc(), $akhir->copy()->utc()])
            ->whereIn('sumber_konten.sentimen', ['positif', 'netral', 'negatif'])
            ->selectRaw('sumber_konten.sentimen as sentimen, count(distinct sumber_konten.id) as jumlah')->groupBy('sumber_konten.sentimen')->pluck('jumlah', 'sentimen');

        return ['negatif' => (int) ($hitung['negatif'] ?? 0), 'total' => (int) $hitung->sum()];
    }

    /**
     * Statistik sentimen postingan (yang terhubung ke alert dalam cakupan) pada periode waktu masuk sistem (created_at) [mulai, akhir], dihitung per postingan berbeda.
     * topik = per sentimen, 5 topik dengan postingan bersentimen itu terbanyak (kunci dan label sama dengan trenPerTopik; satu topik boleh di beberapa kolom);
     * komposisi = postingan topik itu per sentimen; level hanya diisi pada sentimen negatif (level alert utama topiknya).
     * level_negatif = jumlah postingan negatif menurut level tertinggi di antara alert-nya.
     *
     * berita = bagian jumlah yang berasal dari media online; sisanya medsos.
     *
     * $platform = kode platform yang disaring (kosong = semua); per_platform selalu tanpa saringan itu, untuk angka pil.
     *
     * @param  list<string>  $platform
     * @return array{per_platform: array<string, int>, jumlah: array<string, int>, berita: array<string, int>, lain: int, belum: int, topik: array<string, list<array{kode: string, label: string, tautan: string, total: int, komposisi: array<string, int>, level: ?LevelIsu}>>, level_negatif: array<string, int>}
     */
    public function statistikSentimen(Pengguna $pengguna, \Carbon\CarbonInterface $mulai, \Carbon\CarbonInterface $akhir, array $platform = []): array
    {
        $isu = $this->cakupan->isu($pengguna);
        $kunci = self::KUNCI_TOPIK;
        $dasar = fn () => $this->dasarTopik($isu)
            ->whereBetween('sumber_konten.created_at', [$mulai->copy()->utc(), $akhir->copy()->utc()])
            ->when($platform !== [], fn ($q) => $q->whereIn('sumber_konten.platform', $platform));

        $perPlatform = $this->dasarTopik($isu)->whereBetween('sumber_konten.created_at', [$mulai->copy()->utc(), $akhir->copy()->utc()])
            ->whereIn('sumber_konten.sentimen', ['positif', 'netral', 'negatif'])
            ->selectRaw('sumber_konten.platform as platform, count(distinct sumber_konten.id) as jumlah')->groupBy('sumber_konten.platform')->pluck('jumlah', 'platform')
            ->map(fn ($n) => (int) $n)->all();

        $hitung = $dasar()->selectRaw('sumber_konten.sentimen as sentimen, count(distinct sumber_konten.id) as jumlah, count(distinct case when sumber_konten.platform = ? then sumber_konten.id end) as berita', [Platform::MediaOnline->value])
            ->groupBy('sumber_konten.sentimen')->get()->keyBy('sentimen');
        $jumlah = $berita = [];
        foreach (['positif', 'netral', 'negatif'] as $s) {
            $jumlah[$s] = (int) ($hitung[$s]->jumlah ?? 0);
            $berita[$s] = (int) ($hitung[$s]->berita ?? 0);
        }

        $lain = (int) ($hitung['lain']->jumlah ?? 0);

        // Topik penyumbang per sentimen (10 Des 2026): tiap kolom memeringkat topik menurut postingan bersentimen itu,
        // jadi satu topik boleh muncul di beberapa kolom. komposisi = postingan topik itu per sentimen (periode dan platform yang sama).
        $komposisi = $terakhir = [];
        foreach ($dasar()->whereIn('sumber_konten.sentimen', ['positif', 'netral', 'negatif'])->groupByRaw("$kunci, sumber_konten.sentimen")
            ->selectRaw("$kunci as kunci, sumber_konten.sentimen as sentimen, count(distinct sumber_konten.id) as total, max(sumber_konten.diambil_pada) as terakhir")->get() as $b) {
            $komposisi[$b->kunci] ??= ['positif' => 0, 'netral' => 0, 'negatif' => 0];
            $komposisi[$b->kunci][$b->sentimen] = (int) $b->total;
            $terakhir[$b->kunci][$b->sentimen] = $b->terakhir;
        }
        $peringkat = [];
        foreach (['positif', 'netral', 'negatif'] as $s) {
            $peringkat[$s] = collect($komposisi)->filter(fn ($k) => $k[$s] > 0)->keys()
                ->sort(fn ($x, $y) => [$komposisi[$y][$s], $terakhir[$y][$s], $y] <=> [$komposisi[$x][$s], $terakhir[$x][$s], $x])->take(5)->values()->all();
        }
        // Label dan alert utama sama dengan kartu Topik teramai, supaya topik yang sama bernama sama di mana pun.
        $alert = $this->alertPerKunci($isu, array_values(array_unique(array_merge(...array_values($peringkat)))));
        $topik = array_map(fn (array $daftar) => [], $peringkat);
        foreach ($peringkat as $s => $daftar) {
            foreach ($daftar as $k) {
                $utama = $this->alertUtama($alert[$k]);
                $topik[$s][] = ['kode' => $k, 'label' => $this->labelTopik($utama), 'tautan' => '/alarm?id='.$utama->id, 'total' => $komposisi[$k][$s],
                    'komposisi' => $komposisi[$k], 'level' => $s === 'negatif' ? $utama->level : null];
            }
        }

        // Level postingan = level tertinggi di antara alert-nya; dihitung di SQL (urutan 0..3 dari LevelIsu).
        $urutan = $this->urutanLevelSql();
        $perLevel = DB::query()->fromSub($dasar()->where('sumber_konten.sentimen', 'negatif')->groupBy('sumber_konten.id')
            ->selectRaw("max($urutan) as urutan"), 'p')->selectRaw('urutan, count(*) as jumlah')->groupBy('urutan')->pluck('jumlah', 'urutan');
        $levelNegatif = [];
        foreach (array_reverse(LevelIsu::cases()) as $l) {
            $levelNegatif[$l->value] = (int) ($perLevel[$l->urutan()] ?? 0);
        }

        return ['per_platform' => $perPlatform, 'jumlah' => $jumlah, 'berita' => $berita, 'lain' => $lain, 'belum' => (int) $hitung->sum('jumlah') - array_sum($jumlah) - $lain, 'topik' => $topik, 'level_negatif' => $levelNegatif,
            'mention' => $this->mentionAkunResmi($pengguna, $isu, $mulai, $akhir, $platform)];
    }

    /** Ungkapan SQL urutan level alert (0..3), dipakai angka level dan daftar postingannya supaya selalu sama. */
    private function urutanLevelSql(): string
    {
        return 'case isu.level '.collect(LevelIsu::cases())->map(fn (LevelIsu $l) => "when '{$l->value}' then {$l->urutan()}")->implode(' ').' end';
    }

    /**
     * Postingan satu sentimen pada periode, terbaru dulu: himpunan yang sama dengan angka statistikSentimen (postingan berbeda dari alert dalam cakupan).
     * isu = id alert terbaru tiap postingan dalam cakupan, untuk tautan ke Data Sentimen.
     *
     * @param  list<string>  $platform  kode platform yang disaring (kosong = semua)
     * @param  ?LevelIsu  $level  hanya postingan yang level tertingginya ini
     * @return array{total: int, postingan: \Illuminate\Support\Collection<int, SumberKonten>, isu: \Illuminate\Support\Collection<int, int>}
     */
    public function postinganSentimen(Pengguna $pengguna, string $sentimen, \Carbon\CarbonInterface $mulai, \Carbon\CarbonInterface $akhir, int $batas = 100, array $platform = [], ?LevelIsu $level = null): array
    {
        $isu = $this->cakupan->isu($pengguna);
        $dasar = fn () => $this->dasarTopik($isu)->where('sumber_konten.sentimen', $sentimen)
            ->when($platform !== [], fn ($q) => $q->whereIn('sumber_konten.platform', $platform))
            ->whereBetween('sumber_konten.created_at', [$mulai->copy()->utc(), $akhir->copy()->utc()]);
        // Level postingan = level tertinggi alert-nya (sama dengan level_negatif), jadi disaring lewat himpunan id.
        if ($level) {
            $semua = $dasar;
            $dasar = fn () => $semua()->whereIn('sumber_konten.id', $semua()->groupBy('sumber_konten.id')->havingRaw('max('.$this->urutanLevelSql().') = ?', [$level->urutan()])->select('sumber_konten.id'));
        }
        // shortcut: hanya $batas postingan terbaru yang dimuat, beri halaman bila pengguna perlu menelusuri semuanya.
        $postingan = SumberKonten::query()->whereIn('id', $dasar()->select('sumber_konten.id'))->orderByDesc('diambil_pada')->orderByDesc('id')->limit($batas)->get();

        return ['total' => $dasar()->distinct()->count('sumber_konten.id'), 'postingan' => $postingan,
            'isu' => $dasar()->whereIn('sumber_konten.id', $postingan->modelKeys())->groupBy('sumber_konten.id')->selectRaw('sumber_konten.id as id, max(isu.id) as isu_id')->pluck('isu_id', 'id')];
    }

    /**
     * Lima satuan yang paling banyak di-tag akun-nya pada periode (postingan jenis 'tag' + komentar yang men-tag),
     * hanya satuan dalam cakupan pengguna: Mabes semua, Polda satuan di wilayahnya.
     *
     * @param  list<string>  $platform  kode platform yang disaring (kosong = semua)
     * @param  ?string  $cari  nama satuan atau handle akun resminya; bila tidak ada yang cocok, teks/akun postingan dan komentar (tanpa membedakan huruf besar-kecil; '@' di depan diabaikan)
     * @param  string  $urut  jumlah | negatif (porsi negatif terbesar) | positif (porsi positif terbesar); selain itu (terbaru/terlama) satuan tetap urut jumlah
     * @param  bool  $kapolri  tambah baris khusus Kapolri di urutan pertama (Mention base); jumlahnya ikut total dan hitungan per platform
     * @param  ?string  $buka  baris yang dibuka di Mention base (id satuan, atau 'kapolri'): diberi $bukaN isi terbaru, bukan $contoh
     * @param  ?string  $sentimen  negatif | netral | positif | belum (belum dinilai); null = semua
     * @param  ?string  $isi  urutan isi tiap baris: negatif | positif | terbaru | terlama; null = negatif bila $urut negatif, selain itu terbaru
     * @param  ?list<int>  $wilayah  id satuan (Polda dan turunannya): hanya akun resmi satuan itu, dan baris Kapolri dari alert di wilayah itu
     * @return array{total: int, perPlatform: array<string, int>, daftar: list<array{nama: string, jumlah: int, negatif: int, tautan: string, contoh: list<array{teks: string, platform: string, sentimen: ?string, tautan: ?string}>}>}
     */
    public function mentionAkunResmi(Pengguna $pengguna, $isu, \Carbon\CarbonInterface $mulai, \Carbon\CarbonInterface $akhir, array $platform = [], int $tampil = 5, int $contoh = 3, ?string $cari = null, string $urut = 'jumlah', bool $kapolri = false, ?string $buka = null, int $bukaN = 50, ?string $sentimen = null, ?string $isi = null, ?array $wilayah = null): array
    {
        $rentang = [$mulai->copy()->utc(), $akhir->copy()->utc()];
        // Komentar ikut platform postingan induknya.
        $induk = fn ($q, string $kolom) => $q->when($platform !== [], fn ($q) => $q->whereIn($kolom, DB::table('sumber_konten')->whereIn('platform', $platform)->select('id')));
        $satuan = $this->cakupan->satuan($pengguna)->select('satuan.id')->when($wilayah !== null, fn ($q) => $q->whereIn('satuan.id', $wilayah));
        $isi ??= $urut === 'negatif' ? 'negatif' : 'terbaru';
        $cari = ltrim(trim((string) $cari), '@');
        $kataKapolri = array_values(array_filter(array_map('trim', explode(',', mb_strtolower((string) config('ews.mention.kapolri'))))));
        $cariKecil = mb_strtolower($cari);
        $namaKapolri = trim((string) config('ews.mention.kapolri_nama'));
        // Kotak cari juga dicocokkan dengan nama Kapolri, jadi "@suyudi" tetap membuka baris Kapolri walau "suyudi" bukan kata pencocok teks.
        $cocokCari = collect([...$kataKapolri, mb_strtolower($namaKapolri)])->filter()->contains(fn ($k) => str_contains($cariKecil, $k) || str_contains($k, $cariKecil));
        $teks = null;
        if ($cari !== '') {
            // shortcut: '_' dan '%' tidak di-escape (SQLite tidak mengenal escape '\' bawaan); '_' tetap cocok dengan '_' asli, hanya sedikit lebih longgar.
            $like = '%'.$cari.'%';
            $cocok = (clone $satuan)->where(fn ($q) => $q->whereLike('satuan.nama', $like)->orWhereIn('satuan.id', DB::table('akun_medsos_satuan')->whereLike('handle', $like)->select('satuan_id')));
            if ($cocok->exists() || ($kapolri && $cocokCari)) {
                $satuan = $cocok;
            } else {
                // Bukan nama satuan, handle akun resmi, atau Kapolri: cari di teks dan akun pengunggah postingan/komentar (mis. "@ra0_186", "@pidum_bareskrim").
                $teks = fn ($q, string $t) => $q->where(fn ($w) => $w->whereLike("$t.teks", $like)->orWhereLike("$t.akun", $like));
            }
        }
        // Pil sentimen (QC 15 Des): 'belum' = belum dinilai Autonomus (sentimen kosong). Berlaku untuk hitungan, baris, dan contoh.
        $saringSentimen = fn ($q, string $t) => match ($sentimen) {
            null => $q,
            'belum' => $q->whereNull("$t.sentimen"),
            default => $q->where("$t.sentimen", $sentimen),
        };
        $saring = fn ($q, string $t) => $saringSentimen($teks ? $teks($q, $t) : $q, $t);
        $idIsu = (clone $isu)->select('isu.id');
        // Hitungan per platform mengabaikan saringan platform supaya pil platform tetap menunjukkan semua pilihan; facebook_group masuk facebook.
        $perPlatform = [];
        $tambah = function ($baris) use (&$perPlatform) {
            foreach ($baris as $k => $n) {
                $k = $k === 'facebook_group' ? 'facebook' : $k;
                $perPlatform[$k] = ($perPlatform[$k] ?? 0) + (int) $n;
            }
        };
        $tambah($saring($this->dasarTopik($isu), 'sumber_konten')->whereBetween('sumber_konten.created_at', $rentang)->where('mention.jenis', 'tag')->whereIn('mention.akun_resmi_satuan_id', $satuan)
            ->groupBy('sumber_konten.platform')->selectRaw('sumber_konten.platform as p, count(distinct sumber_konten.id) as n')->pluck('n', 'p'));
        $tambah($saring(DB::table('komentar_postingan as k'), 'k')->join('sumber_konten as s', 's.id', '=', 'k.sumber_konten_id')->whereBetween('k.diambil_pada', $rentang)->whereIn('k.menyebut_satuan_id', $satuan)
            ->whereIn('k.sumber_konten_id', DB::table('mention')->whereIn('isu_id', $idIsu)->select('sumber_konten_id'))
            ->groupBy('s.platform')->selectRaw('s.platform as p, count(*) as n')->pluck('n', 'p'));
        $postingan = $saring($this->dasarTopik($isu), 'sumber_konten')->whereBetween('sumber_konten.created_at', $rentang)
            ->when($platform !== [], fn ($q) => $q->whereIn('sumber_konten.platform', $platform))
            ->where('mention.jenis', 'tag')->whereIn('mention.akun_resmi_satuan_id', $satuan)->groupBy('mention.akun_resmi_satuan_id')
            ->selectRaw("mention.akun_resmi_satuan_id as satuan_id, count(distinct sumber_konten.id) as total, count(distinct case when sumber_konten.sentimen = 'negatif' then sumber_konten.id end) as negatif, count(distinct case when sumber_konten.sentimen = 'positif' then sumber_konten.id end) as positif")
            ->get()->keyBy('satuan_id');
        $komentar = $induk($saring(DB::table('komentar_postingan'), 'komentar_postingan'), 'sumber_konten_id')->whereBetween('diambil_pada', $rentang)->whereIn('menyebut_satuan_id', $satuan)
            ->whereIn('sumber_konten_id', DB::table('mention')->whereIn('isu_id', (clone $isu)->select('isu.id'))->select('sumber_konten_id'))
            ->groupBy('menyebut_satuan_id')
            ->selectRaw("menyebut_satuan_id as satuan_id, count(*) as total, sum(case when sentimen = 'negatif' then 1 else 0 end) as negatif, sum(case when sentimen = 'positif' then 1 else 0 end) as positif")
            ->get()->keyBy('satuan_id');
        $nama = Satuan::query()->whereIn('id', $postingan->keys()->merge($komentar->keys())->unique())->pluck('nama', 'id');
        $daftar = $nama->map(fn ($n, $id) => [
            'id' => $id,
            'nama' => $n,
            'jumlah' => (int) ($postingan[$id]->total ?? 0) + (int) ($komentar[$id]->total ?? 0),
            'negatif' => (int) ($postingan[$id]->negatif ?? 0) + (int) ($komentar[$id]->negatif ?? 0),
            'positif' => (int) ($postingan[$id]->positif ?? 0) + (int) ($komentar[$id]->positif ?? 0),
            'tautan' => '/alarm?'.http_build_query(['mention' => 1, 'q' => $n]),
        ])->sortBy(match ($urut) {
            'negatif', 'positif' => [fn ($a, $b) => $b[$urut] * $a['jumlah'] <=> $a[$urut] * $b['jumlah'], ['jumlah', 'desc'], ['nama', 'asc']],
            default => [['jumlah', 'desc'], ['nama', 'asc']],
        })->values();

        // Contoh isi: $contoh terbaru dari kueri postingan ($pos, alias sumber_konten) dan komentar ($kom, alias k/s), saringan platform ikut.
        $contohDari = function ($pos, $kom, string $kunci) use ($platform, $contoh, $buka, $bukaN, $isi) {
            $contoh = $kunci === $buka ? $bukaN : $contoh;
            // Satu baris per postingan walau terhubung ke lebih dari satu data; levelnya diambil yang tertinggi. Level hanya untuk postingan negatif.
            $urutan = collect(LevelIsu::cases())->map(fn (LevelIsu $l) => "when '{$l->value}' then {$l->urutan()}")->implode(' ');
            $level = fn ($r) => $r->sentimen === 'negatif' && $r->lv !== null ? collect(LevelIsu::cases())->first(fn (LevelIsu $l) => $l->urutan() === (int) $r->lv) : null;
            // Paling negatif (QC 15 Des): Negatif (Kritis → Rendah) → Netral → Positif → Tidak terkait → Belum dinilai, lalu terbaru.
            // Paling positif (QC 16 Des): Positif → Netral → Negatif (Rendah → Kritis) → Tidak terkait → Belum dinilai. Terbaru/Terlama: waktu saja.
            // Diurutkan di SQL sebelum limit, supaya yang tampil memang yang teratas, bukan lima terbaru yang diacak ulang.
            $peringkatIsi = ['negatif' => ['negatif', 'netral', 'positif', 'lain'], 'positif' => ['positif', 'netral', 'negatif', 'lain']][$isi] ?? null;
            $peringkat = fn (string $kolom) => "case $kolom ".collect($peringkatIsi)->map(fn ($s, $i) => "when '$s' then $i")->implode(' ').' else 4 end';
            $arahLevel = $isi === 'positif' ? 'asc' : 'desc';
            $arahWaktu = $isi === 'terlama' ? 'asc' : 'desc';
            $pos = $pos->when($platform !== [], fn ($q) => $q->whereIn('sumber_konten.platform', $platform))
                ->when($peringkatIsi, fn ($q) => $q->orderByRaw($peringkat('sumber_konten.sentimen'))->orderByRaw("coalesce(max(case isu.level $urutan end), -1) $arahLevel"))
                ->orderBy('sumber_konten.diambil_pada', $arahWaktu)->limit($contoh)->groupBy('sumber_konten.id')
                ->get(['sumber_konten.id', 'sumber_konten.teks', 'sumber_konten.platform', 'sumber_konten.sentimen', 'sumber_konten.tautan', 'sumber_konten.diambil_pada', DB::raw("max(case isu.level $urutan end) as lv")])
                ->map(fn ($r) => ['teks' => $r->teks, 'platform' => $r->platform, 'sentimen' => $r->sentimen, 'level' => $level($r), 'tautan' => $r->tautan, 'waktu' => $r->diambil_pada]);
            // Komentar tidak punya data sendiri, jadi tanpa level: level postingan induknya bukan level komentar itu.
            $kom = $kom->when($platform !== [], fn ($q) => $q->whereIn('s.platform', $platform))
                ->when($peringkatIsi, fn ($q) => $q->orderByRaw($peringkat('k.sentimen')))
                ->orderBy('k.diambil_pada', $arahWaktu)->limit($contoh)->get(['k.teks', 'k.sentimen', 'k.tautan', 'k.diambil_pada', 's.platform', 's.tautan as tautan_induk'])
                ->map(fn ($r) => ['teks' => $r->teks, 'platform' => $r->platform, 'sentimen' => $r->sentimen, 'level' => null, 'tautan' => $r->tautan ?: $r->tautan_induk, 'waktu' => $r->diambil_pada]);
            // Gabungan postingan dan komentar diurutkan lagi dengan aturan yang sama; komentar (tanpa level) di belakang postingan berlevel.
            $tingkat = fn ($c) => $peringkatIsi === null ? 0 : (($i = array_search($c['sentimen'], $peringkatIsi, true)) === false ? 4 : $i);
            $semua = $pos->concat($kom)->filter(fn ($c) => trim((string) $c['teks']) !== '')->sortBy([
                fn ($a, $b) => $tingkat($a) <=> $tingkat($b),
                fn ($a, $b) => $peringkatIsi === null ? 0 : ($arahLevel === 'asc' ? 1 : -1) * (($a['level']?->urutan() ?? -1) <=> ($b['level']?->urutan() ?? -1)),
                fn ($a, $b) => ($arahWaktu === 'asc' ? 1 : -1) * ((string) $a['waktu'] <=> (string) $b['waktu']),
            ]);

            return $semua->take($contoh)
                ->map(fn ($c) => ['teks' => \Illuminate\Support\Str::limit(trim((string) $c['teks']), 160)] + collect($c)->except(['teks', 'waktu'])->all())->values()->all();
        };
        $komentarDalamCakupan = fn ($isu) => $saring(DB::table('komentar_postingan as k'), 'k')->join('sumber_konten as s', 's.id', '=', 'k.sumber_konten_id')->whereBetween('k.diambil_pada', $rentang)
            ->whereIn('k.sumber_konten_id', DB::table('mention')->whereIn('isu_id', (clone $isu)->select('isu.id'))->select('sumber_konten_id'));
        // Hanya untuk $tampil satuan yang tampil: postingan yang men-tag + komentar yang menyebut satuan itu.
        $lima = $daftar->take($tampil)->map(fn ($d) => $d + ['contoh' => $contohDari(
            $saring($this->dasarTopik($isu), 'sumber_konten')->whereBetween('sumber_konten.created_at', $rentang)->where('mention.jenis', 'tag')->where('mention.akun_resmi_satuan_id', $d['id']),
            $komentarDalamCakupan($isu)->where('k.menyebut_satuan_id', $d['id']), (string) $d['id'])]);

        // Baris khusus Kapolri di urutan pertama (hanya bila $kapolri dan $cari kosong atau cocok dengan salah satu kata ews.mention.kapolri):
        // postingan dalam cakupan, selain unggahan akun resmi sendiri, dan komentarnya yang teksnya memuat salah satu kata itu. Tampil walau nol.
        // shortcut: LIKE '%kapolri%' ikut mencocokkan "Wakapolri"; pakai batas kata per driver DB bila itu mengganggu.
        $jumlahKapolri = 0;
        if ($kapolri && $kataKapolri !== [] && ($cari === '' || $cocokCari)) {
            $sebut = fn ($q, string $kolom) => $q->where(fn ($w) => array_map(fn ($k) => $w->orWhereLike($kolom, '%'.addcslashes($k, '%_\\').'%'), $kataKapolri));
            // Saringan Polda: baris Kapolri hanya dari alert di wilayah itu (QC 16 Des).
            $isuKapolri = $wilayah === null ? $isu : (clone $isu)->whereIn('isu.satuan_wilayah_id', $wilayah);
            $pos = fn () => $sebut($saringSentimen($this->dasarTopik($isuKapolri), 'sumber_konten')->whereBetween('sumber_konten.created_at', $rentang)->where('mention.jenis', '<>', 'langsung'), 'sumber_konten.teks');
            $kom = fn () => $sebut($komentarDalamCakupan($isuKapolri), 'k.teks');
            $hitung = $pos()->groupBy('sumber_konten.platform')
                ->selectRaw("sumber_konten.platform as p, count(distinct sumber_konten.id) as n, count(distinct case when sumber_konten.sentimen = 'negatif' then sumber_konten.id end) as neg")->get()
                ->concat($kom()->groupBy('s.platform')->selectRaw("s.platform as p, count(*) as n, sum(case when k.sentimen = 'negatif' then 1 else 0 end) as neg")->get());
            $tambah($hitung->groupBy('p')->map->sum('n'));
            $dipilih = $platform === [] ? $hitung : $hitung->whereIn('p', $platform);
            $jumlahKapolri = (int) $dipilih->sum('n');
            $lima->prepend(['id' => null, 'nama' => 'Kapolri'.($namaKapolri !== '' ? ' · '.$namaKapolri : ''), 'jumlah' => $jumlahKapolri, 'negatif' => (int) $dipilih->sum('neg'),
                'tautan' => '/alarm?'.http_build_query(['q' => 'Kapolri']), 'contoh' => $contohDari($pos(), $kom(), 'kapolri')]);
        }

        return ['total' => (int) $daftar->sum('jumlah') + $jumlahKapolri, 'perPlatform' => $perPlatform, 'daftar' => $lima->all()];
    }

    /**
     * Level tertinggi di antara alert sebuah topik pada akhir tiap hari (WIB), dari riwayat perubahan level.
     * null = belum ada alert pada hari itu.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $alert  baris isu: id, level, created_at
     * @param  \Illuminate\Database\Query\Builder  $idAlert  subkueri id alert yang sama
     * @param  list<string>  $tanggal  Y-m-d
     * @return array<string, ?string>
     */
    private function levelPerHari($alert, $idAlert, array $tanggal): array
    {
        $riwayat = DB::table('isu_level_riwayat')->whereIn('isu_id', $idAlert)->orderBy('id')
            ->get(['isu_id', 'dari', 'ke', 'dicatat_pada'])->groupBy('isu_id');
        $hasil = [];
        foreach ($tanggal as $tgl) {
            $akhir = \Illuminate\Support\Carbon::parse($tgl, 'Asia/Jakarta')->endOfDay()->utc()->toDateTimeString();
            $puncak = null;
            foreach ($alert as $a) {
                if ((string) $a->created_at > $akhir) {
                    continue;
                }
                // Perubahan terakhir sampai akhir hari itu; bila belum ada, level sebelum perubahan pertama sesudahnya.
                $level = $a->level;
                foreach ($riwayat[$a->id] ?? [] as $r) {
                    if ((string) $r->dicatat_pada > $akhir) {
                        $level = $r->dari;
                        break;
                    }
                }
                $l = LevelIsu::from($level);
                $puncak = $puncak === null || $l->urutan() > $puncak->urutan() ? $l : $puncak;
            }
            $hasil[$tgl] = $puncak?->value;
        }

        return $hasil;
    }

    /** Jumlah postingan per platform untuk isu dalam cakupan pengguna (opsional: diambil dalam [mulai, akhir]), urutan tampil platform. @return array<string, int> */
    public function perPlatform(Pengguna $pengguna, ?\Carbon\CarbonInterface $mulai = null, ?\Carbon\CarbonInterface $akhir = null): array
    {
        return \App\Enums\Platform::urutkan($this->sumber($this->cakupan->isu($pengguna))
            ->when($mulai && $akhir, fn ($q) => $q->whereBetween('created_at', [$mulai->copy()->utc(), $akhir->copy()->utc()]))->selectRaw('platform, count(*) as jumlah')->groupBy('platform')
            ->toBase()->pluck('jumlah', 'platform')->map(fn ($n) => (int) $n));
    }

    /**
     * Tambahan interaksi per hari (7 tanggal WIB) untuk satu isu, dari riwayat Pantau viral (9 Des 2026). Hanya kenaikan yang
     * terukur: dihitung sejak postingan pertama kali terlihat (bukan sejak terbit; postingan bisa baru terambil berhari-hari
     * kemudian), dan hari tanpa cek bernilai null, bukan 0 (9 Des 2026). Kenaikan selama hari tanpa cek masuk ke hari cek berikutnya.
     * $satuan 'jam': 24 jam terakhir per jam (10 Des 2026); kuncinya waktu awal jam (ISO, UTC) supaya tampilan memakai zona pengguna.
     * @return array<string, ?int>
     */
    /**
     * Tren per kasus (QC 15 Des 2026): postingan semua sumber di satu topik yang masuk tiap hari (7 hari WIB) dan interaksinya
     * saat ini, dari data yang sudah ada (tanpa pengambilan baru). Hanya alert dalam cakupan pengguna.
     *
     * @return array<string, array{postingan: int, interaksi: int}> "Y-m-d" => angka, urut dari yang terlama
     */
    public function trenKasus(Pengguna $pengguna, int $kejadianId): array
    {
        $kini = now('Asia/Jakarta');
        $hasil = [];
        for ($i = 6; $i >= 0; $i--) {
            $hasil[$kini->copy()->subDays($i)->toDateString()] = ['postingan' => 0, 'interaksi' => 0];
        }
        $isu = $this->cakupan->isu($pengguna)->where('isu.kejadian_id', $kejadianId)->select('isu.id');
        SumberKonten::query()->whereIn('id', Mention::query()->whereIn('isu_id', $isu)->select('sumber_konten_id'))
            ->where('created_at', '>=', $kini->copy()->subDays(6)->startOfDay()->utc())
            ->get(['created_at', 'engagement'])->each(function (SumberKonten $s) use (&$hasil) {
                $tgl = $s->created_at->copy()->setTimezone('Asia/Jakarta')->toDateString();
                if (isset($hasil[$tgl])) {
                    $hasil[$tgl]['postingan']++;
                    $hasil[$tgl]['interaksi'] += (int) $s->engagement;
                }
            });

        return $hasil;
    }

    public function trenIsu(\App\Models\Isu $isu, string $satuan = 'hari'): array
    {
        $perJam = $satuan === 'jam';
        $hari = $perJam ? collect(range(23, 0))->map(fn ($h) => now()->utc()->startOfHour()->subHours($h))
            : collect(range(6, 0))->map(fn ($h) => now('Asia/Jakarta')->subDays($h)->startOfDay());
        $kunci = fn ($mulai) => $perJam ? $mulai->toIso8601String() : $mulai->toDateString();
        $tren = array_fill_keys($hari->map($kunci)->all(), null);

        foreach ($this->sumber(\App\Models\Isu::query()->whereKey($isu->id))->with('metrik')->get() as $s) {
            // Belum pernah dicek Pantau viral: satu-satunya bacaan adalah angka saat pertama kali tersimpan.
            $bacaan = ($s->metrik->isNotEmpty() ? $s->metrik->map(fn ($m) => [$m->diambil_pada, (int) $m->engagement])
                : collect([[$s->created_at ?? $s->diambil_pada, (int) $s->engagement]]))->sortBy(fn ($b) => $b[0]->getTimestamp())->values();
            $sebelum = $bacaan->last(fn ($b) => $b[0]->lt($hari[0]))[1] ?? null;
            foreach ($hari as $mulai) {
                $akhir = $perJam ? $mulai->copy()->endOfHour() : $mulai->copy()->endOfDay();
                $diHari = $bacaan->filter(fn ($b) => $b[0]->gte($mulai) && $b[0]->lte($akhir));
                if ($diHari->isEmpty()) {
                    continue;
                }
                $kini = $diHari->last()[1];
                $tgl = $kunci($mulai);
                $tren[$tgl] = ($tren[$tgl] ?? 0) + max(0, $kini - ($sebelum ?? $diHari->first()[1]));
                $sebelum = $kini;
            }
        }

        return $tren;
    }

    private function sumber($isu)
    {
        return SumberKonten::query()
            ->whereIn('id', Mention::query()->whereIn('isu_id', $isu->select('isu.id'))->select('sumber_konten_id'));
    }

    /** Jumlah postingan per hari WIB: hari-hari dalam $rentang, tanpa rentang 7 hari terakhir. @return array<string, int> */
    private function tren($sumber, ?array $rentang = null): array
    {
        $mulai = $rentang ? $rentang[0]->copy()->timezone('Asia/Jakarta')->startOfDay() : now('Asia/Jakarta')->subDays(6)->startOfDay();
        $akhir = $rentang ? $rentang[1]->copy()->timezone('Asia/Jakarta') : now('Asia/Jakarta');
        $tren = [];
        for ($hari = $mulai->copy(); $hari->lte($akhir); $hari = $hari->addDay()) {
            $tren[$hari->toDateString()] = 0;
        }

        $tanggal = \App\Support\Zona::tanggalWibSql('created_at');
        $jumlah = (clone $sumber)->where('created_at', '>=', $mulai->copy()->utc())
            ->selectRaw("{$tanggal} as tanggal, count(*) as jumlah")->groupByRaw($tanggal)->pluck('jumlah', 'tanggal');

        foreach ($jumlah as $hari => $n) {
            if (array_key_exists($hari, $tren)) {
                $tren[$hari] = (int) $n;
            }
        }

        return $tren;
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasTiket($query): array
    {
        $perStatus = $this->hitungPer(clone $query, 'status', StatusTiket::cases());

        $aktif = array_sum(array_intersect_key($perStatus, array_flip([
            StatusTiket::Terkirim->value,
            StatusTiket::DalamPenanganan->value,
            StatusTiket::KonfirmasiLapangan->value,
            StatusTiket::MenungguValidasi->value,
            StatusTiket::Dikembalikan->value,
        ])));

        $poin = (clone $query)->whereNotNull('poin_respons');

        return [
            'total' => array_sum($perStatus),
            'per_status' => $perStatus,
            'dalam_proses' => $aktif,
            'tertangani' => $perStatus[StatusTiket::Tertangani->value],
            'melewati_sla' => (clone $query)
                ->whereNotIn('status', StatusTiket::nilaiSelesai())
                ->where('sla_batas_at', '<', now())
                ->count(),
            'poin_respons_total' => (int) (clone $poin)->sum('poin_respons'),
            'poin_respons_rata2' => round((float) (clone $poin)->avg('poin_respons'), 2),
        ];
    }

    /**
     * Hitung per nilai enum, dengan nol untuk nilai yang tidak muncul.
     *
     * @param  array<int, \UnitEnum>  $cases
     * @return array<string, int>
     */
    private function hitungPer($query, string $kolom, array $cases): array
    {
        $hasil = $query->select($kolom, DB::raw('count(*) as jumlah'))->groupBy($kolom)->pluck('jumlah', $kolom);

        $keluaran = [];

        foreach ($cases as $case) {
            $keluaran[$case->value] = (int) ($hasil[$case->value] ?? 0);
        }

        return $keluaran;
    }
}
