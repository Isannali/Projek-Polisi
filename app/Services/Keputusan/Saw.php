<?php

namespace App\Services\Keputusan;

use App\Enums\StatusTiket;
use App\Enums\StatusVerifikasi;
use App\Models\Isu;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Simple Additive Weighting: tiap kriteria dinormalisasi terhadap alternatif terbaik (benefit: x/maks, cost: min/x),
 * dikalikan bobotnya, lalu dijumlah. Alternatif dengan nilai terbesar adalah yang paling perlu didahulukan.
 */
class Saw
{
    /**
     * Kriteria peringkat alert: kunci => [label, bobot, jenis]. Jumlah bobot 1.
     * Level paling berat supaya alert Tinggi yang diam tetap di atas alert Sedang berskor penuh.
     * Sentimen negatif, komentar, share, dan tayangan tidak jadi kriteria sendiri: semuanya sudah membentuk skor (SkorEws),
     * jadi menghitungnya lagi berarti menimbang hal yang sama dua kali. Ditetapkan 4 Desember 2026.
     * Ini bawaan; bobot yang berlaku diatur di Sistem › Alert langkah 3 (ParameterService::bobotUrutan).
     */
    public const KRITERIA = [
        'level' => ['Level (Rendah 1 sampai Kritis 4)', 0.40, 'benefit'],
        'skor' => ['Skor Potensi Viral', 0.25, 'benefit'],
        'laju' => ['Kecepatan naik skor per jam', 0.25, 'benefit'],
        'postingan' => ['Jumlah postingan', 0.10, 'benefit'],
    ];

    /** Alternatif yang ikut dihitung: alert berskor tertinggi yang belum selesai ditangani. */
    public const MAKS_ALTERNATIF = 200;

    public function __construct(private readonly LacakLevel $lacak) {}

    /**
     * @param  array<int|string, array<string, float|int>>  $alternatif  nilai mentah per kriteria
     * @param  array<string, array{0: string, 1: float, 2: string}>  $kriteria
     * @return array<int|string, array{nilai: float, r: array<string, float>}>  urut nilai terbesar dulu
     */
    public static function peringkat(array $alternatif, array $kriteria = self::KRITERIA): array
    {
        $hasil = array_fill_keys(array_keys($alternatif), ['nilai' => 0.0, 'r' => []]);
        foreach ($kriteria as $kunci => [, $bobot, $jenis]) {
            $kolom = array_map(fn (array $a) => (float) ($a[$kunci] ?? 0), $alternatif);
            $maks = $kolom === [] ? 0.0 : max($kolom);
            $min = $kolom === [] ? 0.0 : min($kolom);
            foreach ($kolom as $id => $x) {
                // Cost: nilai terkecil adalah yang terbaik; nol berarti sudah terbaik.
                $r = $jenis === 'cost' ? ($x > 0 ? $min / $x : 1.0) : ($maks > 0 ? $x / $maks : 0.0);
                $hasil[$id]['r'][$kunci] = round($r, 4);
                $hasil[$id]['nilai'] += $bobot * $r;
            }
        }
        foreach ($hasil as &$h) {
            $h['nilai'] = round($h['nilai'], 4);
        }
        unset($h);
        uasort($hasil, fn (array $a, array $b) => $b['nilai'] <=> $a['nilai']);

        return $hasil;
    }

    /**
     * Peringkat alert dalam cakupan yang diberikan. Alert tidak relevan dan yang tiketnya sudah selesai tidak ikut.
     *
     * @return list<array{peringkat: int, isu: Isu, nilai: float, r: array<string, float>, mentah: array<string, float>, prakiraan: ?array, titik: int, jejak: list<float>}>
     */
    public function alert(Builder $cakupanIsu, int $maks = 10): array
    {
        $isu = $cakupanIsu->negatif()->where('status_verifikasi', '!=', StatusVerifikasi::TidakRelevan->value)
            ->whereDoesntHave('tiket', fn (Builder $t) => $t->whereIn('status', StatusTiket::nilaiSelesai()))
            // Level dulu: skor bisa 100% pada alert berlevel Sedang (bukti belum cukup), jadi skor saja bisa menyisihkan yang Kritis.
            ->orderByRaw("case level when 'kritis' then 3 when 'tinggi' then 2 when 'sedang' then 1 else 0 end desc")
            ->orderByDesc('skor')->orderByDesc('id')->limit(self::MAKS_ALTERNATIF)
            ->with(['kejadian:id,judul', 'satuanWilayah:id,nama', 'sumber'])->withExists('tiket')->get()->keyBy('id');
        if ($isu->isEmpty()) {
            return [];
        }

        $metrik = DB::table('mention')->whereIn('mention.isu_id', $isu->keys())->groupBy('mention.isu_id')
            ->selectRaw('mention.isu_id, count(*) as postingan')->pluck('postingan', 'isu_id');
        $jejak = DB::table('isu_level_log')->whereIn('isu_id', $isu->keys())->where('pada', '>=', now()->subDay())
            ->orderBy('pada')->get(['isu_id', 'skor', 'pada'])->groupBy('isu_id');

        $mentah = [];
        $prakiraan = [];
        foreach ($isu as $id => $item) {
            $prakiraan[$id] = $this->lacak->prakiraan($jejak[$id] ?? collect(), app(\App\Services\Ews\LevelOtomatis::class)->plafon($item->sumber));
            $mentah[$id] = [
                'level' => (float) (array_search($item->level->value, ['rendah', 'sedang', 'tinggi', 'kritis'], true) + 1),
                'skor' => (float) $item->skor,
                // Skor yang turun tidak menambah prioritas.
                'laju' => max(0.0, (float) ($prakiraan[$id]['per_jam'] ?? 0)),
                'postingan' => (float) ($metrik[$id] ?? 0),
            ];
        }

        $hasil = [];
        foreach (array_slice(self::peringkat($mentah, app(\App\Services\Konfigurasi\ParameterService::class)->bobotUrutan()), 0, $maks, true) as $id => $h) {
            $hasil[] = ['peringkat' => count($hasil) + 1, 'isu' => $isu[$id], 'mentah' => $mentah[$id], 'prakiraan' => $prakiraan[$id], 'titik' => count($jejak[$id] ?? []),
                'jejak' => array_map(fn ($t) => (float) $t->skor, ($jejak[$id] ?? collect())->all())] + $h;
        }

        return $hasil;
    }
}
