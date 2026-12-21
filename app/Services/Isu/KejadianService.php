<?php

namespace App\Services\Isu;

use App\Models\Isu;
use App\Models\Kejadian;
use App\Models\Satuan;
use App\Models\TopikBesar;
use App\Services\Ews\SkorEws;
use App\Services\Ingesti\KlasifikasiAi;
use App\Services\Konfigurasi\ParameterService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Topik di atas alert: alert tetap satu per postingan, autonomus menentukan mana yang membahas kejadian yang sama.
 * Skor topik memakai rumus skor Potensi Viral (porsi negatif) atas semua postingannya, sama seperti skor alert.
 */
class KejadianService
{
    private const HARI_TERBUKA = 7;

    private const MAKS_PILIHAN = 40;

    public function __construct(private readonly KlasifikasiAi $ai, private readonly SkorEws $skor, private readonly ParameterService $parameter) {}

    /** Tanpa jawaban autonomus (mati, kuota habis, gagal) alert dibiarkan tanpa topik. */
    public function kelompokkan(Isu $isu, string $teks, array $konfigurasi, CarbonInterface $sekarang): void
    {
        [$terbuka, $contoh] = $this->pilihan($sekarang, $isu->satuan_wilayah_id);

        $hasil = $this->ai->cocokkanKejadian($konfigurasi, $teks, $terbuka, $contoh);

        if ($hasil === null) {
            return;
        }

        $label = $hasil['kata_kunci'] ?? '';
        $kejadian = $hasil['id'] !== null
            ? Kejadian::findOrFail($hasil['id'])
            : Kejadian::create(['judul' => $hasil['judul'], 'label' => $label ?: null, 'terakhir_pada' => $sekarang]);
        // Kata kunci pendek hanya mengisi yang masih kosong, tidak menimpa.
        $kejadian->update(['terakhir_pada' => $sekarang] + ($kejadian->label === null && $label !== '' ? ['label' => $label] : []));
        $isu->update(['kejadian_id' => $kejadian->id]);
        $this->selaraskanWilayah($kejadian->id);
        // Kasus yang ramai lagi menghangatkan topik besarnya.
        if ($kejadian->topik_besar_id !== null) {
            TopikBesar::query()->whereKey($kejadian->topik_besar_id)->update(['terakhir_pada' => $sekarang]);
        }
        // Kasus baru dicarikan topik besarnya (satu panggilan per kasus, bukan per postingan); kegagalan tidak boleh menghentikan ingesti.
        if ($hasil['id'] === null) {
            try {
                app(TopikBesarService::class)->kelompokkan($kejadian, $konfigurasi, $sekarang);
            } catch (\Throwable $galat) {
                \Illuminate\Support\Facades\Log::warning('Topik besar gagal: '.class_basename($galat));
            }
        }
    }

    /**
     * Wilayah alert dalam satu topik diselaraskan ke satuan paling spesifik (QC 15 Des 2026): alert di Polda Jatim ikut
     * Polresta Malang Kota bila semua wilayah topik itu di bawahnya satu garis. Bila wilayahnya bercabang (dua Polres) alert
     * dibiarkan. Alert tanpa wilayah tetap milik Mabes, jadi tidak dipindah. Wilayah yang ditetapkan operator dan alert yang
     * sudah bertiket juga tidak diubah.
     *
     * @return array<int, array{dari: ?int, ke: int}> isu_id => perpindahan
     */
    public function selaraskanWilayah(int $kejadianId, bool $simpan = true): array
    {
        $alert = Isu::query()->where('kejadian_id', $kejadianId)->get(['id', 'satuan_wilayah_id']);
        if ($alert->count() < 2) {
            return [];
        }
        $path = Satuan::query()->whereIn('id', $alert->pluck('satuan_wilayah_id')->filter()->unique())->pluck('path', 'id');
        $kunci = \App\Models\Tiket::query()->whereIn('isu_id', $alert->pluck('id'))->pluck('isu_id')
            ->merge(\App\Models\AuditLog::query()->where('aksi', 'isu.wilayah')->where('entitas', 'isu')->whereIn('entitas_id', $alert->pluck('id'))->pluck('entitas_id'))
            ->flip();
        $pindah = [];
        foreach ($alert as $isu) {
            $p = $path[$isu->satuan_wilayah_id] ?? null;
            if ($p === null || substr_count($p, '/') < 3) {
                continue; // tanpa wilayah atau Mabes (akar)
            }
            $turunan = $path->filter(fn (string $q) => $q !== $p && str_starts_with($q, $p));
            if ($turunan->isEmpty() || $kunci->has($isu->id)) {
                continue;
            }
            $terdalam = $turunan->sortByDesc(fn (string $q) => substr_count($q, '/'))->keys()->first();
            // Satu garis: tiap turunan adalah leluhur (atau diri) satuan terdalam.
            if ($turunan->every(fn (string $q) => str_starts_with($path[$terdalam], $q))) {
                $pindah[$isu->id] = ['dari' => $isu->satuan_wilayah_id, 'ke' => (int) $terdalam];
            }
        }
        if ($simpan) {
            foreach ($pindah as $id => $p) {
                Isu::query()->whereKey($id)->update(['satuan_wilayah_id' => $p['ke']]);
                app(\App\Services\Audit\AuditLogger::class)->catat(null, 'isu.wilayah_topik', 'isu', $id, ['satuan_wilayah_id' => $p['dari']], ['satuan_wilayah_id' => $p['ke'], 'kejadian_id' => $kejadianId]);
            }
        }

        return $pindah;
    }

    /**
     * Topik terbuka sebagai pilihan autonomus: yang punya alert di Polda yang sama didahulukan, sisanya nasional menurut
     * yang terbaru (kasus bisa lintas Polda, jadi Polda lain tidak dikecualikan). Contoh = teks postingan awal tiap topik.
     *
     * @return array{0: array<int, string>, 1: array<int, string>} [id => judul, id => contoh]
     */
    private function pilihan(CarbonInterface $sekarang, ?int $satuanId): array
    {
        $dasar = fn () => Kejadian::query()->where('terakhir_pada', '>=', $sekarang->copy()->subDays(self::HARI_TERBUKA))->latest('terakhir_pada');
        $polda = $satuanId === null ? null : Satuan::query()->where('jenis', 'polda')
            ->whereIn('id', array_filter(explode('/', (string) Satuan::query()->whereKey($satuanId)->value('path'))))->value('path');
        $judul = $polda === null ? [] : $dasar()->whereIn('id', Isu::query()->select('kejadian_id')->whereNotNull('kejadian_id')
            ->whereIn('satuan_wilayah_id', Satuan::query()->select('id')->where('path', 'like', $polda.'%')))
            ->limit(self::MAKS_PILIHAN)->pluck('judul', 'id')->all();
        $judul += $dasar()->whereNotIn('id', array_keys($judul))->limit(self::MAKS_PILIHAN - count($judul))->pluck('judul', 'id')->all();

        $awal = Isu::query()->whereIn('kejadian_id', array_keys($judul))->groupBy('kejadian_id')->selectRaw('kejadian_id, min(id) as isu_id')->toBase()->pluck('isu_id', 'kejadian_id');
        // Urut menurun supaya pluck menyisakan postingan paling awal tiap alert.
        $teks = DB::table('mention')->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id')
            ->whereIn('mention.isu_id', $awal->values())->orderByDesc('sumber_konten.id')->pluck('sumber_konten.teks', 'mention.isu_id');

        return [$judul, $awal->map(fn ($isuId) => (string) ($teks[$isuId] ?? ''))->all()];
    }

    /**
     * Ringkasan topik dari alert yang boleh dilihat pengguna. "Awal" adalah postingan paling awal yang
     * tertangkap, belum tentu sumber aslinya.
     *
     * @param  Collection<int, Isu>  $alert  alert satu topik, sudah dimuat relasi sumber
     * @return array{jumlah: int, platform: int, engagement: int, impresi: int, skor: float, baris: Collection, awal: ?int, pendorong: ?int}
     */
    public function ringkasan(Collection $alert): array
    {
        $baris = $alert->flatMap(fn (Isu $isu) => $isu->sumber->map(fn ($sumber) => ['isu' => $isu, 'sumber' => $sumber]))
            ->unique(fn (array $b) => $b['sumber']->id)
            ->sortBy(fn (array $b) => $b['sumber']->diambil_pada)
            ->values();
        $sumber = $baris->pluck('sumber');
        $engagement = (int) $sumber->sum('engagement');

        $skor = $sumber->isEmpty() ? 0.0 : (float) $this->skor->porsiNegatif($sumber, (bool) $this->parameter->nilai('komentar_aktif'))['skor'];

        return [
            'jumlah' => $sumber->count(),
            'platform' => $sumber->pluck('platform')->unique()->count(),
            'engagement' => $engagement,
            'impresi' => (int) $sumber->where('impresi_tersedia', true)->sum('impresi'),
            'skor' => $skor,
            'baris' => $baris,
            'awal' => $sumber->first()?->id,
            'pendorong' => $sumber->sortByDesc('engagement')->first()?->id,
        ];
    }
}
