<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Eskalasi\EskalasiService;
use App\Services\Wilayah\CakupanTiket;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Aksi eskalasi dari halaman Eskalasi batas penanganan. */
class EskalasiController extends Controller
{
    public function __construct(
        private readonly CakupanTiket $cakupan,
        private readonly EskalasiService $eskalasi,
    ) {}

    public function ingatkanPic(Request $request, int $id): RedirectResponse
    {
        return $this->jalankan($request, $id, fn ($tiket, $aktor) => $this->eskalasi->ingatkanPic($tiket, $aktor), 'Pengingat terkirim.');
    }

    public function eskalasikan(Request $request, int $id): RedirectResponse
    {
        return $this->jalankan($request, $id, fn ($tiket, $aktor) => $this->eskalasi->eskalasikan($tiket, $aktor, 'Lewat batas waktu respons ('.\App\Support\Zona::durasi((int) $tiket->sla_batas_at?->diffInMinutes(now()), true).').'), 'Tiket dieskalasi.');
    }

    public function perpanjangSla(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:300']]);

        return $this->jalankan($request, $id, fn ($tiket, $aktor) => $this->eskalasi->perpanjangSla($tiket, $aktor, $data['alasan']), 'Batas waktu diperpanjang 1 jam.');
    }

    public function ambilAlih(Request $request, int $id): RedirectResponse
    {
        return $this->jalankan($request, $id, fn ($tiket, $aktor) => $this->eskalasi->ambilAlih($tiket, $aktor, 'Command Center mengambil alih tiket yang lewat batas waktu.'), 'Tercatat diambil alih. Satuan sudah diberi tahu. Status tiket tidak berubah.');
    }

    private function jalankan(Request $request, int $id, callable $aksi, string $sukses): RedirectResponse
    {
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();

        try {
            $hasil = $aksi($tiket, $request->user());
        } catch (AuthorizationException|DomainException $e) {
            return redirect('/eskalasi')->withErrors(['aksi' => $e->getMessage()]);
        }

        // Aksi yang tahu siapa penerimanya mengembalikan kalimat sendiri.
        return redirect('/eskalasi')->with('status', is_string($hasil) ? $hasil : $sukses);
    }
}
