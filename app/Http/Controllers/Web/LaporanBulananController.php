<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Rekap\RekapBulanan;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** PDF laporan bulanan nasional dengan template Polri (sampul Polisi Bersama Masyarakat, 16:9), sama gaya dengan Laporan aduan. */
class LaporanBulananController extends Controller
{
    public function __invoke(Request $request, RekapBulanan $rekap): Response
    {
        abort_unless(RekapBulanan::bolehLihat($request->user()), 403, 'Laporan bulanan nasional hanya untuk tingkat Mabes.');

        $bulanIni = CarbonImmutable::now('Asia/Jakarta')->startOfMonth();
        $bulan = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', $request->teks('bulan'), 'Asia/Jakarta'), null, false);
        $bulan = $bulan && $bulan->lte($bulanIni) && $bulan->year >= 2020 ? $bulan : $bulanIni;   // tidak dibatasi 12 bulan: laporan tahun-tahun lalu tetap bisa dibuka
        $berjalan = $bulan->equalTo($bulanIni);

        $pdf = Pdf::loadView('laporan.bulanan-pdf', [
            'bulan' => $bulan,
            'sampai' => $berjalan ? CarbonImmutable::now('Asia/Jakarta') : null,
            'data' => $rekap->ringkasanBulan($bulan),
        ])->setPaper([0, 0, 1440, 810])->setOption('isFontSubsettingEnabled', true);
        $nama = 'laporan-bulanan-'.$bulan->format('Y-m').'.pdf';

        return ($request->boolean('lihat') ? $pdf->stream($nama) : $pdf->download($nama))->header('Cache-Control', 'private, no-store');
    }
}
