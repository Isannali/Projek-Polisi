<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Enums\LevelIsu;
use App\Enums\StatusTiket;
use App\Models\Isu;
use App\Models\Pengguna;
use App\Models\PushLangganan;
use App\Notifications\IsuNotifikasi;
use App\Services\Wilayah\CakupanTiket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class NotifikasiController extends Controller
{
    public function __construct(private readonly CakupanTiket $cakupan) {}

    public function index(Request $request): View
    {
        $pengguna = $request->user();
        $daftar = $pengguna->notifications()->latest()->paginate(20)->withQueryString();
        $this->pasangTautanAman($pengguna, $daftar->getCollection());

        return view('notifikasi.index', [
            'daftar' => $daftar,
            'belumDibaca' => $pengguna->unreadNotifications()->count(),
        ]);
    }

    public function panel(Request $request): View
    {
        $pengguna = $request->user();
        $daftar = $pengguna->notifications()->latest()->limit(8)->get();
        $this->pasangTautanAman($pengguna, $daftar);

        return view('notifikasi.panel', [
            'daftar' => $daftar,
            'belumDibaca' => $pengguna->unreadNotifications()->count(),
        ]);
    }

    /** Simpan langganan Web Push peramban ini. Endpoint yang sama pindah ke pengguna yang sedang masuk. */
    public function langganPush(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:500', 'url:https'],
            'keys.p256dh' => ['required', 'string', 'max:200'],
            'keys.auth' => ['required', 'string', 'max:100'],
        ]);

        PushLangganan::updateOrCreate(['endpoint' => $data['endpoint']], [
            'pengguna_id' => $request->user()->id,
            'p256dh' => $data['keys']['p256dh'],
            'auth' => $data['keys']['auth'],
        ]);

        return response()->json(['ok' => true]);
    }

    public function hapusPush(Request $request): JsonResponse
    {
        $endpoint = $request->validate(['endpoint' => ['required', 'string', 'max:500']])['endpoint'];
        PushLangganan::where('pengguna_id', $request->user()->id)->where('endpoint', $endpoint)->delete();

        return response()->json(['ok' => true]);
    }

    private function pasangTautanAman(Pengguna $pengguna, Collection $data): void
    {
        $idTiket = $data->pluck('data.tiket_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $idIsu = $data->pluck('data.isu_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $tiketDiizinkan = $idTiket->isEmpty() ? collect() : $this->cakupan->tiket($pengguna)->whereIn('id', $idTiket)->pluck('id')->map(fn ($id) => (int) $id);
        $isuDiizinkan = $idIsu->isEmpty() ? collect() : $this->cakupan->isu($pengguna)->whereIn('id', $idIsu)->pluck('id')->map(fn ($id) => (int) $id);

        $data->each(function (DatabaseNotification $notifikasi) use ($pengguna, $tiketDiizinkan, $isuDiizinkan) {
            $idTiket = (int) ($notifikasi->data['tiket_id'] ?? 0);
            $idIsu = (int) ($notifikasi->data['isu_id'] ?? 0);
            $tujuan = $idTiket && $tiketDiizinkan->contains($idTiket)
                ? '/tiket/'.$idTiket
                // Tanpa menu Alert (peran Polda): buka kurva alert itu di Ringkasan, yang terbuka untuk semua peran.
                : ($idIsu && $isuDiizinkan->contains($idIsu) ? ($pengguna->punyaHak(\App\Enums\Hak::MenuAlarm) ? '/alarm?id='.$idIsu : '/ringkasan?isu='.$idIsu.'#rk-grafik') : null);
            if (str_starts_with((string) ($notifikasi->data['tautan'] ?? ''), '/laporan-pagi/')) {
                $tujuan = $notifikasi->data['tautan'];
            }
            if (($notifikasi->data['siaran'] ?? false) && $pengguna->punyaHak(\App\Enums\Hak::MenuAlarm)) {
                $tujuan = '/live';
            }

            $notifikasi->setAttribute('tautan_aman', $tujuan);
        });
    }

    public function hitungBelumDibaca(Request $request): JsonResponse
    {
        // Polling 15 detik dari halaman yang terbuka sekaligus menjadi pemicu pengambilan per jam.
        app(\App\Services\Ingesti\PemicuPerJam::class)->cek();

        $belumDibaca = $request->user()->unreadNotifications()->count();
        $terbaru = $belumDibaca > 0
            ? $request->user()->unreadNotifications()->latest()->first(['id', 'data'])
            : null;

        // data adalah kolom TEXT di Postgres, jadi disaring di PHP (bukan where JSON).
        $idKritis = $request->user()->unreadNotifications()->where('type', IsuNotifikasi::class)->latest()->limit(100)->get()
            ->filter(fn ($n) => ($n->data['level'] ?? null) === LevelIsu::Kritis->value)
            ->pluck('data.isu_id')->filter()->unique()->values();

        return response()->json([
            'kritis_aktif' => $idKritis->isEmpty() ? 0 : Isu::whereIn('id', $idKritis)->negatif()
                ->where('level', LevelIsu::Kritis->value)->whereDoesntHave('tiket')->count(),
            // Sama dengan badge "terlambat penanganan": tiket aktif dalam cakupan yang lewat batas.
            'terlambat_aktif' => app(CakupanTiket::class)->tiket($request->user())
                ->whereNotIn('status', StatusTiket::nilaiSelesai())->where('sla_batas_at', '<', now())->count(),
            'terbaru_level' => $terbaru?->data['level'] ?? null,
            'belum_dibaca' => $belumDibaca,
            'terbaru_id' => $terbaru?->id,
            'terbaru_judul' => $terbaru?->data['judul'] ?? null,
            'terbaru_isi' => $terbaru?->data['pesan'] ?? $terbaru?->data['isi'] ?? null,
            'terbaru_tautan' => $terbaru?->data['tautan'] ?? $terbaru?->data['url'] ?? null,
        ]);
    }

    public function baca(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $notifikasi = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notifikasi->markAsRead();

        if ($request->expectsJson()) {
            return $this->hitungBelumDibaca($request);
        }

        return back()->with('status', 'Notifikasi ditandai sudah dibaca.');
    }

    public function bacaSemua(Request $request): RedirectResponse|JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        if ($request->expectsJson()) {
            return $this->hitungBelumDibaca($request);
        }

        return back()->with('status', 'Semua notifikasi ditandai sudah dibaca.');
    }
}
