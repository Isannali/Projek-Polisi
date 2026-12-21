<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Satuan;
use App\Services\Laporan\LaporanPagi;
use App\Services\Wilayah\CakupanTiket;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF laporan pagi. Tautan bertanda tangan bisa dibuka tanpa masuk selama 7 hari; akun yang sudah masuk boleh membuka
 * laporan dalam cakupannya walau tanda tangan tidak sah (laporan dibuat di GitHub Actions, yang belum tentu memegang APP_KEY).
 */
class LaporanPagiController extends Controller
{
    public function __invoke(Request $request, int $satuan, LaporanPagi $laporan): Response
    {
        $cakupan = Satuan::findOrFail($satuan);
        $pengguna = $request->user();
        abort_unless($request->hasValidRelativeSignature()
            || ($pengguna && app(CakupanTiket::class)->satuan($pengguna)->whereKey($cakupan->id)->exists()), 403, 'Tautan laporan tidak sah atau di luar wilayah akun Anda.');
        abort_unless(ctype_digit($request->teks('sampai')), 404);
        $sampai = CarbonImmutable::createFromTimestamp((int) $request->query('sampai'), 'Asia/Jakarta');
        $pdf = Pdf::loadView('laporan.pagi-pdf', ['cakupan' => $cakupan, 'sampai' => $sampai] + $laporan->data($cakupan, $sampai))
            ->setPaper('a4', 'landscape')->setOption('isFontSubsettingEnabled', true);

        return $pdf->stream('laporan-pagi-'.$sampai->format('Ymd').'.pdf')->header('Cache-Control', 'private, no-store');
    }
}
