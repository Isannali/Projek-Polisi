<?php

namespace App\Services\Ingesti;

use App\Enums\Platform;
use App\Models\KataKunci;
use App\Models\PengambilanLog;
use App\Models\SumberKonten;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Pembagian kredit pengambilan terjadwal menurut label sentimen dari Autonomus. Semua platform tetap diambil tiap siklus;
 * yang lebih sering menghasilkan postingan berlabel negatif mendapat bagian jatah lebih besar, dan kata kunci yang
 * lebih sering berisi keluhan diambil lebih dulu. Angkanya di config ews.sumber.hemat.
 */
class GiliranPlatform
{
    /**
     * Handle Instagram resmi untuk satu siklus: semua akun pusat (akun Mabes di Master data), lalu akun Polda
     * dalam wilayah pengambilan (null = semua Polda) bergiliran, melanjutkan dari siklus sebelumnya. Paling banyak $jumlah
     * akun, dan selalu paling sedikit satu akun Polda bila ada.
     *
     * @param  list<string>|null  $cakupan  kode Polda
     * @return list<string>
     */
    public static function akunInstagram(?array $cakupan, int $jumlah): array
    {
        $pusat = array_values(array_filter(AkunResmi::pusat()['instagram']));
        $polda = collect(AkunResmi::satuan())
            ->filter(fn (array $s) => str_starts_with((string) ($s['nama'] ?? ''), 'Polda ') && is_string($s['akun']['instagram'] ?? null)
                && ($cakupan === null || in_array($s['polda'] ?? null, $cakupan, true)))
            ->sortBy('polda')->pluck('akun.instagram')->unique()->values();
        if ($polda->isEmpty()) {
            return array_slice($pusat, 0, max(1, $jumlah));
        }
        $ambil = min($polda->count(), max(1, $jumlah - count($pusat)));
        $mulai = (int) \Illuminate\Support\Facades\Cache::get('ews.ingest.instagram.giliran', 0) % $polda->count();
        \Illuminate\Support\Facades\Cache::forever('ews.ingest.instagram.giliran', ($mulai + $ambil) % $polda->count());

        return [...$pusat, ...collect(range(0, $ambil - 1))->map(fn (int $i) => $polda[($mulai + $i) % $polda->count()])->all()];
    }

    /**
     * Akun resmi yang dicari mention-nya satu siklus, sebagai pasangan [platform, handle]: semua akun pusat (akun Mabes di
     * Master data) selalu, lalu $jumlah satuan dari akun satuan di Master data secara bergiliran. Polda tiap siklus;
     * Polres hanya satu slot per siklus (bila $jumlah >= 2), jadi 509 akun tetap bergantian tanpa menghabiskan kredit.
     * $jumlah 0 = tidak ada pencarian.
     *
     * @param  list<string>|null  $cakupan  kode Polda (null = semua)
     * @return list<array{0: string, 1: string}>
     */
    public static function akunMention(?array $cakupan, int $jumlah): array
    {
        if ($jumlah <= 0) {
            return [];
        }
        $pasang = fn (array $akun) => collect($akun)->flatMap(fn ($handles, $platform) => collect((array) $handles)->filter()->map(fn ($h) => [(string) $platform, (string) $h]))->all();
        $hasil = $pasang(AkunResmi::pusat());
        $satuan = collect(AkunResmi::satuan())
            ->filter(fn (array $s) => ($s['akun'] ?? []) !== [] && ($cakupan === null || in_array($s['polda'] ?? null, $cakupan, true)));
        $polres = $jumlah >= 2 ? 1 : 0;
        foreach (['polda' => $jumlah - $polres, 'polres' => $polres] as $jenis => $n) {
            $daftar = $satuan->filter(fn (array $s) => str_starts_with((string) $s['nama'], 'Polda ') === ($jenis === 'polda'))->values();
            if ($n === 0 || $daftar->isEmpty()) {
                continue;
            }
            $n = min($n, $daftar->count());
            $kunci = 'ews.ingest.mention.giliran.'.$jenis;
            $mulai = (int) Cache::get($kunci, 0) % $daftar->count();
            Cache::forever($kunci, ($mulai + $n) % $daftar->count());
            foreach (range(0, $n - 1) as $i) {
                $hasil = [...$hasil, ...$pasang($daftar[($mulai + $i) % $daftar->count()]['akun'])];
            }
        }

        return $hasil;
    }

    /**
     * Akun resmi untuk "Mention base" manual, tanpa giliran dan tanpa menyentuh cache giliran jadwal.
     * null = akun pusat (Mabes) dan akun Polda semua wilayah (tanpa Polres); kode Polda = akun Polda itu dan Polres di bawahnya.
     *
     * @return list<array{0: string, 1: string}> pasangan [platform, handle], unik
     */
    public static function akunMentionManual(?string $kodePolda): array
    {
        $pasang = fn (array $akun) => collect($akun)->flatMap(fn ($handles, $platform) => collect((array) $handles)->filter()->map(fn ($h) => [(string) $platform, (string) $h]))->all();
        $satuan = collect(AkunResmi::satuan());
        $hasil = $kodePolda === null
            ? [...$pasang(AkunResmi::pusat()), ...$satuan->filter(fn (array $s) => str_starts_with((string) $s['nama'], 'Polda '))->flatMap(fn (array $s) => $pasang($s['akun']))->all()]
            : $satuan->filter(fn (array $s) => ($s['polda'] ?? null) === $kodePolda)->flatMap(fn (array $s) => $pasang($s['akun']))->all();

        return collect($hasil)->unique(fn (array $a) => $a[0].'|'.$a[1])->values()->all();
    }

    /**
     * Bagian jatah kredit tiap platform (jumlahnya 1). Platform yang datanya belum cukup memakai rata-rata yang lain.
     *
     * @param  array<int, Platform>  $platforms
     * @return array<string, float>
     */
    public static function bobot(array $platforms, CarbonInterface $kini): array
    {
        if ($platforms === []) {
            return [];
        }
        $sejak = $kini->copy()->subDay();
        $log = PengambilanLog::query()->where('pemicu', 'terjadwal')->where('mulai', '>=', $sejak)->get(['per_platform']);
        $negatif = SumberKonten::query()->where('sentimen', 'negatif')->where('created_at', '>=', $sejak)->groupBy('platform')
            ->selectRaw('platform, count(*) as n')->toBase()->pluck('n', 'platform');
        $hasil = [];
        foreach ($platforms as $platform) {
            $mentah = (int) $log->sum(fn (PengambilanLog $l) => (int) ($l->per_platform[$platform->value]['mentah'] ?? 0));
            $hasil[$platform->value] = $mentah < (int) config('ews.sumber.hemat.mentah_minimal') ? null : (int) ($negatif[$platform->value] ?? 0) / $mentah;
        }
        $ada = array_filter($hasil, fn ($h) => $h !== null);
        $rata = $ada === [] ? 1.0 : array_sum($ada) / count($ada);
        $hasil = array_map(fn ($h) => $h ?? $rata, $hasil);
        $total = array_sum($hasil);
        $minimal = (float) config('ews.sumber.hemat.bobot_minimal');
        $bobot = array_map(fn ($h) => max($minimal, $total > 0 ? $h / $total : 1 / count($hasil)), $hasil);

        return array_map(fn ($b) => $b / array_sum($bobot), $bobot);
    }

    /**
     * Jatah kredit konten jam ini per platform, sebanding bobot. Platform yang jatahnya di bawah jatah_minimal_usd dinaikkan
     * ke batas itu dan selisihnya diambil dari platform lain, jadi totalnya tetap $jamUsd. Bila jam ini tidak cukup untuk
     * semua platform, jatah dibagi rata.
     *
     * @param  array<string, float>  $bobot
     * @return array<string, float>
     */
    public static function jatahUsd(array $bobot, float $jamUsd): array
    {
        if ($bobot === []) {
            return [];
        }
        $minimal = min((float) config('ews.sumber.hemat.jatah_minimal_usd'), $jamUsd / count($bobot));
        $jatah = array_map(fn (float $b) => $b * $jamUsd, $bobot);
        $tetap = [];
        do {
            $naik = array_filter($jatah, fn (float $j, string $k) => ! isset($tetap[$k]) && $j < $minimal - 1e-12, ARRAY_FILTER_USE_BOTH);
            $tetap += array_fill_keys(array_keys($naik), true);
            $bebas = array_sum(array_diff_key($bobot, $tetap));
            $sisa = $jamUsd - $minimal * count($tetap);
            foreach ($jatah as $k => $_) {
                $jatah[$k] = isset($tetap[$k]) ? $minimal : ($bebas > 0 ? $bobot[$k] / $bebas * $sisa : 0.0);
            }
        } while ($naik !== []);

        return $jatah;
    }

    /**
     * Kata kunci diurutkan per tingkat; urutan giliran di dalam tingkat dipertahankan. Data yang belum cukup = tingkat atas.
     * shortcut: di platform satu-run-per-kata (Instagram, Facebook) tingkat bawah bisa lama tidak terambil bila jatahnya
     * selalu habis; beri jatah bergilir per tingkat bila itu terjadi. Platform berdaftar kata dan berita RSS tetap semua kata.
     *
     * @param  Collection<int, KataKunci>  $kata
     * @return Collection<int, KataKunci>
     */
    public static function urutkanKata(Collection $kata, CarbonInterface $kini): Collection
    {
        $batas = (array) config('ews.sumber.hemat.kata.tingkat');

        return $kata->sortBy(function (KataKunci $k) use ($kini, $batas) {
            $bagian = self::bagianNegatif($k, $kini);

            return $bagian === null ? 0 : count(array_filter($batas, fn ($b) => $bagian < $b));
        })->values();
    }

    /**
     * Prioritas sentimen tetap menjadi pengurut saat waktu percobaan sama.
     * Urutan utama adalah percobaan terlama per platform, bukan giliran global.
     * Cache ini bukan penghitung kredit; tidak pernah mengizinkan run.
     */
    public static function urutanPlatform(Collection $kata, Platform $platform): Collection
    {
        $riwayat = (array) Cache::get('ews.ingest.kata_dicoba.'.$platform->value, []);

        // Kata inti (jadwal tema) selalu di depan, supaya tetap dicari tiap jam walau jatah platform habis lebih dulu.
        return $kata->sortBy(fn (KataKunci $k) => [$k->inti ? 0 : 1, (int) ($riwayat[$k->getKey()] ?? 0)])->values();
    }

    /** Hanya kata yang benar-benar mendapatkan izin run dicatat; kuota habis tidak memajukan giliran. */
    public static function catatPercobaan(Platform $platform, Collection $kata, int $jumlah, CarbonInterface $kini): void
    {
        if ($jumlah <= 0) {
            return;
        }
        $kunci = 'ews.ingest.kata_dicoba.'.$platform->value;
        $riwayat = (array) Cache::get($kunci, []);
        foreach ($kata->take($jumlah) as $k) {
            $riwayat[$k->getKey()] = $kini->getTimestamp();
        }
        Cache::put($kunci, $riwayat, now()->addDays(30));
    }

    /** Bagian postingan media sosial kata kunci ini yang berlabel negatif; null bila datanya belum cukup. Berita RSS gratis tidak dihitung. */
    public static function bagianNegatif(KataKunci $kata, CarbonInterface $kini): ?float
    {
        $atur = (array) config('ews.sumber.hemat.kata');
        $hitung = DB::table('isu')->join('mention', 'mention.isu_id', '=', 'isu.id')->join('sumber_konten', 'sumber_konten.id', '=', 'mention.sumber_konten_id')
            ->where('isu.kata_kunci_id', $kata->getKey())->where('sumber_konten.platform', '<>', Platform::MediaOnline->value)
            ->where('sumber_konten.created_at', '>=', $kini->copy()->subDays((int) $atur['hari']))
            ->selectRaw("count(distinct sumber_konten.id) as total, count(distinct case when sumber_konten.sentimen = 'negatif' then sumber_konten.id end) as negatif")->first();

        return (int) $hitung->total < (int) $atur['minimal'] ? null : (int) $hitung->negatif / (int) $hitung->total;
    }
}
