<?php

namespace App\Http\Controllers\Web;

use App\Enums\Hak;
use App\Http\Controllers\Controller;
use App\Services\Konfigurasi\ArsipKontenService;
use App\Services\Konfigurasi\ParameterService;
use DomainException;
use Illuminate\Http\Request;

/** Arsip manual konten yang melewati masa retensi: unduh per bulan, simpan sendiri, lalu hapus dari SAS. */
class ArsipController extends Controller
{
    public function __construct(private readonly ArsipKontenService $arsip) {}

    public function index(Request $request)
    {
        $this->pastikanHak($request);

        $parameter = app(ParameterService::class);
        $hari = (int) $parameter->nilai('retensi_konten_hari');
        // Bulan pertama bisa diarsipkan setelah seluruh bulan itu melewati masa retensi.
        $tertua = \App\Models\SumberKonten::query()->min('diambil_pada');

        return view('admin.arsip', [
            'bulan' => $this->arsip->daftar(),
            'hari' => $hari,
            'retensiOtomatis' => (bool) $parameter->nilai('retensi_aktif'),
            'parameter' => $parameter->daftar(),
            'pertamaBisa' => $tertua ? \Carbon\CarbonImmutable::parse($tertua, 'UTC')->setTimezone('Asia/Jakarta')->startOfMonth()->addMonth()->addDays($hari) : null,
        ]);
    }

    public function unduh(Request $request, string $periode)
    {
        $this->pastikanHak($request);
        try {
            $path = $this->arsip->buatZip($request->user(), $periode);
        } catch (DomainException $e) {
            return back()->withErrors(['arsip' => $e->getMessage()]);
        }

        return response()->download($path, "arsip-sas-{$periode}.zip")->deleteFileAfterSend();
    }

    public function hapus(Request $request, string $periode)
    {
        $this->pastikanHak($request);
        $request->validate(['sudah_disimpan' => ['accepted']], ['sudah_disimpan.accepted' => 'Centang dulu bahwa arsip sudah disimpan di server internal.']);
        try {
            $h = $this->arsip->hapus($request->user(), $periode);
        } catch (DomainException $e) {
            return back()->withErrors(['arsip' => $e->getMessage()]);
        }

        return back()->with('status', sprintf('Arsip %s dihapus dari SAS: %s postingan, %s komentar.', $h['label'], number_format($h['postingan'], 0, ',', '.'), number_format($h['komentar'], 0, ',', '.')));
    }

    private function pastikanHak(Request $request): void
    {
        abort_unless($request->user()->punyaHak(Hak::AdminParameter), 403, 'Peran Anda tidak punya hak akses ke bagian ini.');
    }
}
