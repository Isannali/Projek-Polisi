<?php

namespace App\Http\Controllers\Web;

use App\Enums\Hak;
use App\Http\Controllers\Controller;
use App\Models\Tiket;
use App\Services\Audit\AuditLogger;
use App\Services\Wilayah\CakupanTiket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Tautan pantau: halaman baca-saja tanpa login untuk melihat progres dan bukti satu tiket.
 * Akses hanya lewat token acak yang bisa diganti atau dicabut oleh pembuat tiket.
 */
class PantauTiketController extends Controller
{
    public function __construct(
        private readonly CakupanTiket $cakupan,
        private readonly AuditLogger $audit,
    ) {}

    public function tampil(string $token)
    {
        $tiket = $this->cariTiket($token)->load(['satuanTujuan', 'statusLog', 'bukti', 'isu', 'disposisi.satuan', 'disposisi.perintahSemua.komentar']);

        return response()
            ->view('tiket.pantau', ['tiket' => $tiket, 'langkah' => $tiket->langkah(), 'token' => $token])
            ->header('Cache-Control', 'no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function berkas(string $token, int $bukti)
    {
        $berkas = $this->cariTiket($token)->bukti()->whereKey($bukti)->whereNotNull('berkas_path')->firstOrFail();
        $disk = Storage::disk(config('filesystems.default'));

        abort_unless($disk->exists($berkas->berkas_path), 404);

        return $disk->response($berkas->berkas_path, 'bukti-'.$berkas->id.'.'.pathinfo($berkas->berkas_path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ], $berkas->jenis === 'dokumen' ? 'attachment' : 'inline');
    }

    /** Membuat tautan baru. Bila sudah ada, tautan lama langsung tidak berlaku. */
    public function buat(Request $request, int $id): RedirectResponse
    {
        $tiket = $this->tiketUntukPengelola($request, $id);
        $tiket->forceFill(['token_pantau' => Str::random(40)])->save();
        $this->audit->catat($request->user(), 'tiket.tautan_pantau_buat', 'tiket', $tiket->id);

        return back()->with('status', 'Tautan pantau dibuat. Salin tautan di bawah dan bagikan.');
    }

    public function cabut(Request $request, int $id): RedirectResponse
    {
        $tiket = $this->tiketUntukPengelola($request, $id);
        $tiket->forceFill(['token_pantau' => null])->save();
        $this->audit->catat($request->user(), 'tiket.tautan_pantau_cabut', 'tiket', $tiket->id);

        return back()->with('status', 'Tautan pantau dicabut. Tautan lama tidak bisa dibuka lagi.');
    }

    private function cariTiket(string $token): Tiket
    {
        return Tiket::where('token_pantau', $token)->firstOrFail();
    }

    private function tiketUntukPengelola(Request $request, int $id): Tiket
    {
        $tiket = $this->cakupan->tiket($request->user())->whereKey($id)->firstOrFail();
        abort_unless($request->user()->punyaHak(Hak::TiketBuat), 403);

        return $tiket;
    }
}
