<?php

namespace App\Services\Ews;

use App\Models\Isu;
use Carbon\CarbonInterface;

/**
 * Lonjakan isu (PRD bagian 5 fase 1.4): jumlah mention dalam jendela terakhir dibandingkan
 * dengan rata-rata jendela pada basis sebelumnya. Angka di config/ews.php masih usulan.
 */
class AnomaliDeteksi
{
    /** @param  \Illuminate\Support\Collection<int, \App\Models\SumberKonten>|null  $sumber  postingan isu yang sudah dimuat (hemat kueri) */
    public function deteksi(Isu $isu, CarbonInterface $sekarang, ?\Illuminate\Support\Collection $sumber = null): bool
    {
        $jendela = (int) config('ews.anomali.jendela_jam');
        $basis = (int) config('ews.anomali.basis_jam');

        $awalJendela = $sekarang->copy()->subHours($jendela);
        $awalBasis = $sekarang->copy()->subHours($basis);

        $waktu = ($sumber ?? $isu->sumber()->get())->pluck('diambil_pada');
        $terbaru = $waktu->filter(fn ($w) => $w->gte($awalJendela))->count();
        $sebelumnya = $waktu->filter(fn ($w) => $w->gte($awalBasis) && $w->lt($awalJendela))->count();

        $rataBasis = $sebelumnya / max(1, ($basis - $jendela) / $jendela);

        return $terbaru >= (int) config('ews.anomali.minimal_mention')
            && $terbaru >= (float) config('ews.anomali.rasio') * max(1.0, $rataBasis);
    }
}
