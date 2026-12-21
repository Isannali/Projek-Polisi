<?php

namespace App\Services\Tiket;

use App\Enums\StatusTiket;
use App\Models\KpiLedger;
use App\Models\Pengguna;
use App\Models\Tiket;
use App\Models\TiketBukti;
use App\Services\Konfigurasi\ParameterService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Poin respons jajaran menurut blueprint 27 November 2026 hlm 7. Durasi = ditugaskan sampai ditutup,
 * dalam detik aktif: waktu respon menunggu validasi atau sudah tertangani tidak dihitung. Ditugaskan = pengalihan satuan terakhir, atau status "Terkirim" pertama, atau waktu
 * tiket dibuat. Tabel interval ada di config/ews.php.
 */
class PoinRespons
{
    /** Tambahkan `terkirim_pada` ke query tiket supaya daftar panjang tidak menanyakan log satu per satu. */
    public static function denganPenugasan(Builder $tiket): Builder
    {
        return $tiket->withMin(['statusLog as terkirim_pada' => fn ($q) => $q->where('ke', 'terkirim')], 'waktu');
    }

    public function ditugaskanPada(Tiket $tiket): CarbonInterface
    {
        if ($tiket->dialihkan_pada !== null) {
            return $tiket->dialihkan_pada;
        }

        $terkirim = array_key_exists('terkirim_pada', $tiket->getAttributes())
            ? $tiket->getAttributes()['terkirim_pada']
            : $tiket->statusLog()->where('ke', 'terkirim')->value('waktu');

        return $terkirim === null ? $tiket->created_at : Carbon::parse($terkirim);
    }

    /** Eager load ringan untuk daftar panjang supaya `detikAktif` tidak menanyakan log satu per satu. */
    public static function denganLog(Builder $tiket): Builder
    {
        return $tiket->with('statusLog:id,tiket_id,ke,waktu');
    }

    /**
     * Detik aktif sejak penugasan sampai `$sampai`: waktu di status jeda (menunggu validasi, tertangani) tidak dihitung.
     * Status awal diambil dari log terakhir pada atau sebelum penugasan; jeda mulai saat `ke` berstatus jeda dan berakhir saat bukan.
     */
    public function detikAktif(Tiket $tiket, CarbonInterface $sampai): int
    {
        $mulai = $this->ditugaskanPada($tiket);
        $log = $tiket->relationLoaded('statusLog') ? $tiket->statusLog : $tiket->statusLog()->get(['id', 'tiket_id', 'ke', 'waktu']);

        $jeda = false;
        $titik = $mulai;
        $aktif = 0;
        foreach ($log as $baris) {
            $ke = in_array($baris->ke, [StatusTiket::MenungguValidasi, StatusTiket::Tertangani], true);
            if ($baris->waktu->lte($mulai)) {
                $jeda = $ke;

                continue;
            }
            if ($baris->waktu->gte($sampai)) {
                break;
            }
            if (! $jeda) {
                $aktif += $titik->diffInSeconds($baris->waktu, false);
            }
            $jeda = $ke;
            $titik = $baris->waktu;
        }
        if (! $jeda) {
            $aktif += $titik->diffInSeconds($sampai, false);
        }

        return (int) max(0, floor($aktif));
    }

    /** Detik aktif sejak penugasan sampai ditutup, atau sampai sekarang bila masih berjalan. */
    public function durasiDetik(Tiket $tiket): int
    {
        return $this->detikAktif($tiket, $tiket->ditutup_pada ?? now());
    }

    /** Rata-rata lama penanganan (detik) tiket pada query, null bila kosong. Dibaca bertahap, tidak memuat semua baris. */
    public function rataDurasiDetik(Builder $tiket): ?float
    {
        $jumlah = 0;
        $total = 0;
        foreach (self::denganLog(self::denganPenugasan($tiket))->select('tiket.*')->lazy(500) as $baris) {
            $total += $this->durasiDetik($baris);
            $jumlah++;
        }

        return $jumlah === 0 ? null : $total / $jumlah;
    }

    /** Poin interval, tanpa bonus. */
    public function poinDasar(int $detik): int
    {
        foreach (app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_respons') as $baris) {
            if ($detik < $baris['kurang_dari_detik']) {
                return $baris['poin'];
            }
        }

        return (int) app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_di_atas_tiga_jam');
    }

    public static function batasPenaltiDetik(): int
    {
        return (int) max(array_column(app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_respons'), 'kurang_dari_detik'));
    }

    /**
     * Poin penyelesaian. Bukti yang diunggah sebelum pengembalian terakhir dianggap ditolak validator. Bila
     * tiket punya penerima link, waktunya saat penerima aktif terakhir selesai; null selama ada yang belum.
     */
    public function penyelesaian(Tiket $tiket): ?int
    {
        $sejak = $this->pengembalianTerakhir($tiket);
        $bukti = TiketBukti::query()->where('tiket_id', $tiket->id)->where('tahap', 'penyelesaian')
            ->when($sejak, fn ($q) => $q->where('waktu', '>', $sejak));
        $penerima = $tiket->penerimaWajib()->pluck('id');

        if ($penerima->isEmpty()) {
            $waktu = $bukti->min('waktu');
        } else {
            // Bukti pertama per penerima dalam satu kueri; selesai bila semua penerima sudah mengunggah.
            $pertama = $bukti->whereIn('disposisi_id', $penerima)->groupBy('disposisi_id')
                ->selectRaw('disposisi_id, min(waktu) as pertama')->pluck('pertama', 'disposisi_id');
            $waktu = $pertama->count() < $penerima->count() ? null : $pertama->max();
        }

        return $waktu === null ? null
            : $this->tabel($this->menitSejakTerkirim($tiket, $waktu), app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_penyelesaian'), app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_penyelesaian_lewat'));
    }

    public function poinDariMenit(CarbonInterface $dari, CarbonInterface $sampai, bool $penyelesaian = false): int
    {
        return $penyelesaian
            ? $this->tabel($this->menit($dari, $sampai), app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_penyelesaian'), app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_penyelesaian_lewat'))
            : $this->poinDasar((int) max(0, floor($dari->diffInSeconds($sampai, false))));
    }

    public function pengembalianTerakhir(Tiket $tiket): ?string
    {
        return $tiket->batasUlang();
    }

    /**
     * Poin saat tiket ditutup. Tanpa bukti penyelesaian: 0, atau minus bila batas terakhir sudah lewat,
     * supaya tidak mengunggah rilis tidak lebih menguntungkan daripada terlambat.
     */
    public function penyelesaianSaatTutup(Tiket $tiket): int
    {
        $lewat = $this->menitSejakTerkirim($tiket, now()->toDateTimeString()) > collect(app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_penyelesaian'))->max('maks_menit');

        return $this->penyelesaian($tiket) ?? ($lewat ? (int) app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_penyelesaian_lewat') : 0);
    }

    private function menitSejakTerkirim(Tiket $tiket, string $bukti): int
    {
        // Tiket yang dialihkan dinilai sejak dialihkan, sama dengan poin respons.
        return intdiv($this->detikAktif($tiket, Carbon::parse($bukti)), 60);
    }

    /** @param  list<array{maks_menit: int, poin: int}>  $tabel */
    private function tabel(int $menit, array $tabel, int $lewat): int
    {
        foreach ($tabel as $baris) {
            if ($menit <= $baris['maks_menit']) {
                return $baris['poin'];
            }
        }

        return $lewat;
    }

    private function menit(CarbonInterface $dari, CarbonInterface $sampai): int
    {
        return (int) max(0, floor($dari->diffInSeconds($sampai, false) / 60));
    }

    /** Poin bila tiket ditutup sekarang. Ditampilkan berlabel "estimasi" sebelum tiket ditutup. */
    public function estimasi(Tiket $tiket): int
    {
        // Bonus kolaborasi dengan penggiat media sosial atau homeless media (PRD 10.3; bisa dibuat 0 di Parameter).
        $bonus = $tiket->kolaborasi_media ? (int) app(ParameterService::class)->nilai('bonus_kolaborasi') : 0;

        return $this->poinDasar($this->durasiDetik($tiket)) + $bonus;
    }

    /** Alasan satu kalimat di balik poin estimasi, dari durasi ditugaskan sampai ditutup (atau sampai sekarang). */
    public function alasanEstimasi(Tiket $tiket): string
    {
        $detik = $this->durasiDetik($tiket);
        $lama = \App\Support\Zona::durasi(intdiv($detik, 60));

        foreach (app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_respons') as $baris) {
            if ($detik < $baris['kurang_dari_detik']) {
                return 'durasi '.$lama.', '.lcfirst($baris['label']);
            }
        }

        return 'durasi '.$lama.', lebih dari '.\App\Support\Zona::durasi(intdiv(self::batasPenaltiDetik(), 60));
    }

    /** Poin final tiket yang ditutup. Tanpa bukti, tidak ada poin. */
    public function hitung(Tiket $tiket): ?int
    {
        return TiketBukti::query()->where('tiket_id', $tiket->id)->exists() ? $this->estimasi($tiket) : null;
    }

    /**
     * SQL (alias tabel `tiket`) untuk tiket tujuan Polda yang dikerjakan lewat link: ada bukti penyelesaian dari
     * link satuan di bawah Polda. Pelaksananya penerima link, bukan Polda; instansi luar tetap milik Polda.
     */
    public static function sqlDieksekusiLewatLink(): string
    {
        $jenis = "'mabes', 'polda', '".\App\Models\Satuan::INSTANSI."'";

        return "(exists (select 1 from satuan st where st.id = tiket.satuan_tujuan_id and st.jenis = 'polda')"
            ." and exists (select 1 from tiket_bukti tb join tiket_disposisi td on td.id = tb.disposisi_id join satuan sd on sd.id = td.satuan_id"
            ." where tb.tiket_id = tiket.id and tb.tahap = 'penyelesaian' and sd.jenis not in ({$jenis})))";
    }

    /** Satuan pelaksana: penerima link pertama yang menyerahkan bukti penyelesaian bila tiket Polda dikerjakan lewat link, selain itu satuan tujuan. */
    public function satuanPelaksana(Tiket $tiket): int
    {
        if (! Tiket::query()->whereKey($tiket->id)->whereRaw(self::sqlDieksekusiLewatLink())->exists()) {
            return $tiket->satuan_tujuan_id;
        }

        return (int) TiketBukti::query()->where('tiket_bukti.tiket_id', $tiket->id)->where('tahap', 'penyelesaian')
            ->join('tiket_disposisi as td', 'td.id', '=', 'tiket_bukti.disposisi_id')
            ->join('satuan as sd', 'sd.id', '=', 'td.satuan_id')
            ->whereNotIn('sd.jenis', ['mabes', 'polda', \App\Models\Satuan::INSTANSI])
            ->orderBy('tiket_bukti.id')->value('td.satuan_id');
    }

    /** Catat poin penutupan ini. Dipanggil di dalam transaksi penutupan, setelah `poin_respons` diisi. */
    public function catat(Tiket $tiket, Pengguna $aktor): void
    {
        if ($tiket->poin_respons === null) {
            return;
        }

        KpiLedger::create([
            'tiket_id' => $tiket->id,
            'satuan_id' => $this->satuanPelaksana($tiket),
            'urutan_tutup' => (int) KpiLedger::where('tiket_id', $tiket->id)->max('urutan_tutup') + 1,
            'jenis' => 'poin',
            'versi_kebijakan' => app(\App\Services\Konfigurasi\ParameterService::class)->versiPoin(),
            'ditugaskan_pada' => $this->ditugaskanPada($tiket),
            'diterima_pada' => $tiket->statusLog()->where('ke', 'dalam_penanganan')->value('waktu'),
            'bukti_pada' => TiketBukti::where('tiket_id', $tiket->id)->min('waktu'),
            'ditutup_pada' => $tiket->ditutup_pada,
            'durasi_detik' => $this->durasiDetik($tiket),
            'poin' => $tiket->poin_respons,
            'oleh_pengguna_id' => $aktor->id,
            'waktu' => now(),
        ]);
    }

    /**
     * Tiket dialihkan ke satuan lain: satuan lama tetap menanggung penalti bila responsnya (bukti pertama sejak
     * ditugaskan) tidak ada atau lewat batas penalti sampai saat dialihkan. Dibaca halaman KPI sebagai tiket
     * tanpa respons satuan lama; satuan baru dinilai dari saat dialihkan.
     */
    public function catatSebelumAlih(Tiket $tiket, Pengguna $aktor): void
    {
        $mulai = $this->ditugaskanPada($tiket);
        $bukti = TiketBukti::where('tiket_id', $tiket->id)->where('waktu', '>=', $mulai)->min('waktu');
        // Polda yang sudah mengembalikan tiket (bukan wilayahnya) dihitung merespons saat itu, bukan saat Mabes mengalihkan.
        $akhir = collect([$bukti ? Carbon::parse($bukti) : null, $tiket->minta_alih_pada, now()])->filter()->min();
        $detik = (int) $mulai->diffInSeconds($akhir, true);

        if ($detik < self::batasPenaltiDetik()) {
            return;
        }

        KpiLedger::create([
            'tiket_id' => $tiket->id,
            'satuan_id' => $tiket->satuan_tujuan_id,
            'urutan_tutup' => KpiLedger::where('tiket_id', $tiket->id)->where('jenis', 'dialihkan')->count() + 1,
            'jenis' => 'dialihkan',
            'versi_kebijakan' => app(\App\Services\Konfigurasi\ParameterService::class)->versiPoin(),
            'ditugaskan_pada' => $mulai,
            'bukti_pada' => $bukti,
            'ditutup_pada' => now(),
            'durasi_detik' => $detik,
            'poin' => (int) app(\App\Services\Konfigurasi\ParameterService::class)->poin('poin_di_atas_tiga_jam'),
            'oleh_pengguna_id' => $aktor->id,
            'waktu' => now(),
        ]);
    }

    /** Tiket dibuka lagi: tulis pembalikan untuk poin terakhir. Baris lama tidak diubah. */
    public function balikkan(Tiket $tiket, Pengguna $aktor): void
    {
        $terakhir = KpiLedger::where('tiket_id', $tiket->id)->whereIn('jenis', ['poin', 'pembalikan'])->orderByDesc('urutan_tutup')->orderByDesc('id')->first();

        if ($terakhir === null || $terakhir->jenis !== 'poin') {
            return;
        }

        KpiLedger::create(array_merge($terakhir->only($terakhir->getFillable()), [
            'jenis' => 'pembalikan',
            'poin' => -$terakhir->poin,
            'oleh_pengguna_id' => $aktor->id,
            'waktu' => now(),
        ]));
    }
}
