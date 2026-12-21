<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Satuan;
use App\Services\Laporan\LaporanAduan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laporan penanganan aduan media sosial (harian, mingguan, bulanan, rentang) untuk Polda dan Mabes:
 * unduh PDF, atau buat tautan bertanda tangan yang bisa dibuka tanpa masuk selama 7 hari.
 */
class LaporanAduanController extends Controller
{
    public const BERLAKU_HARI = 7;

    public function __construct(private readonly LaporanAduan $laporan) {}

    public function unduh(Request $request): Response
    {
        return $this->pdf($this->cakupan($request), $request->all(), unduh: ! $request->boolean('lihat'));
    }

    public function bagikan(Request $request): RedirectResponse
    {
        $cakupan = $this->cakupan($request);
        $periode = $this->laporan->periode($request->all());
        $polda = $this->poldaDipilih($cakupan, $request->all());
        $tautan = URL::temporarySignedRoute('laporan.aduan.publik', now()->addDays(self::BERLAKU_HARI), [
            'satuan' => $cakupan->id, 'polda' => $polda?->id, // null dibuang dari tautan
            'jenis' => $periode['jenis'], 'tanggal' => $periode['tanggal'],
            'dari' => $periode['dari']->toDateString(), 'sampai' => $periode['sampai']->toDateString(),
            'kategori' => implode(',', $periode['kategori']) ?: null, // null dibuang dari tautan; tanda tangan mengunci kategori
            'tiket' => implode(',', $periode['tiket']) ?: null, // postingan pilihan ikut terkunci di tanda tangan
        ]);

        return redirect('/laporan#laporan-aduan')->with('tautan_laporan', ['url' => $tautan, 'label' => $periode['label']]);
    }

    /** Daftar postingan (tiket) sesuai waktu dan saringan di form, untuk dicentang sebelum laporan dibuat. */
    public function daftar(Request $request): View
    {
        $cakupan = $this->cakupan($request);
        $periode = $this->laporan->periode($request->all());

        return view('laporan._pilih-postingan', ['pilihan' => $this->laporan->pilihan($this->poldaDipilih($cakupan, $request->all()) ?? $cakupan, $periode['dari'], $periode['sampai'], $periode['kategori'])]);
    }

    /** Tautan bertanda tangan: cakupan dan periode terkunci di tanda tangan, jadi tidak bisa diubah ke satuan lain. */
    public function publik(Request $request, int $satuan): Response
    {
        return $this->pdf(Satuan::findOrFail($satuan), $request->query(), unduh: false);
    }

    /** Filter Polda: hanya Polda di dalam cakupan; isian lain (id satuan lain, bukan Polda) diabaikan, artinya semua Polda. */
    private function poldaDipilih(Satuan $cakupan, array $isian): ?Satuan
    {
        $id = (int) ($isian['polda'] ?? 0);

        return $id > 0 ? Satuan::query()->denganTurunan($cakupan)->where('jenis', 'polda')->find($id) : null;
    }

    private function pdf(Satuan $cakupan, array $isian, bool $unduh): Response
    {
        // Polda terpilih menjadi cakupan laporan: baris, ringkasan, dan nama di sampul mengikutinya.
        $dipilih = $this->poldaDipilih($cakupan, $isian);
        $cakupan = $dipilih ?? $cakupan;
        $periode = $this->laporan->periode($isian);
        $baris = $this->laporan->baris($cakupan, $periode['dari'], $periode['sampai'], $periode['kategori'], $periode['tiket']);
        $pdf = Pdf::loadView('laporan.aduan-pdf', [
            'periode' => $periode,
            'cakupan' => $cakupan,
            'baris' => $baris,
            'ringkasan' => $this->laporan->ringkasan($baris),
            'harian' => $periode['jenis'] === 'hari', // kolom Langkah Rekomendasi hanya di laporan harian
        ])->setPaper([0, 0, 1440, 810])->setOption('isFontSubsettingEnabled', true); // 1440×810 = ukuran template Canva; tanpa subsetting font utuh membuat PDF ~1 MB
        $nama = 'laporan-aduan-'.$periode['dari']->format('Ymd').($periode['jenis'] === 'hari' ? '' : '-'.$periode['sampai']->format('Ymd')).($periode['kategori'] ? '-'.implode('-', $periode['kategori']) : '').($dipilih ? '-'.Str::slug($dipilih->nama) : '').'.pdf';

        return ($unduh ? $pdf->download($nama) : $pdf->stream($nama))->header('Cache-Control', 'private, no-store');
    }

    /** Cakupan laporan = satuan penugasan aktif pertama (Mabes berarti semua satuan). */
    private function cakupan(Request $request): Satuan
    {
        $cakupan = $request->user()->perananAktif()->first()?->cakupan;
        abort_unless($cakupan instanceof Satuan, 403, 'Akun belum punya wilayah satuan.');

        return $cakupan;
    }
}
