<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Isu;
use App\Services\Ingesti\KlasifikasiAi;
use App\Services\Ingesti\PengaturanAi;
use App\Services\Keputusan\LacakLevel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Menu Penunjang keputusan: hanya penugasan tingkat Mabes, datanya semua Polda. */
class KeputusanController extends Controller
{
    public function index(Request $request, LacakLevel $lacak, PengaturanAi $ai, \App\Services\Wilayah\CakupanTiket $cakupan)
    {
        abort_unless(LacakLevel::bolehLihat($request->user()), 403);
        $hari = $this->hari($request);
        $isu = $request->filled('isu') ? Isu::with(['kejadian:id,judul', 'satuanWilayah:id,nama'])->find((int) $request->query('isu')) : null;
        $ringkasan = $lacak->ringkasan(now()->subDays($hari));
        // Nomor tiket hanya ditautkan bila tiketnya bisa dibuka pengguna ini; selain itu tautan berakhir di halaman tidak ditemukan.
        $idTiket = array_map(fn (array $b) => $b['tiket']->id, $ringkasan['tiket']);
        $tiketTerbuka = $idTiket !== [] && $cakupan->bisaMelihatTiket($request->user())
            ? $cakupan->tiket($request->user())->whereKey($idTiket)->pluck('tiket.id')->flip()->all() : [];

        return view('keputusan', $ringkasan + [
            'tiketTerbuka' => $tiketTerbuka,
            'hari' => $hari,
            'terpilih' => $isu,
            // Tanpa pilihan: kurva gabungan semua alert semua Polda, sama seperti /ringkasan untuk Mabes.
            'grafik' => $isu ? $lacak->grafik($isu) : $lacak->gabungan(Isu::query()),
            'nilaiTerpilih' => $isu ? collect($ringkasan['tiket'])->first(fn (array $n) => $n['tiket']->isu_id === $isu->id) : null,
            'bacaan' => Cache::get("keputusan.bacaan.v2.{$hari}"),
            'aiAktif' => $ai->aktif() !== null,
        ]);
    }

    /** Bacaan autonomus atas angka yang sama dengan halaman; disimpan 6 jam supaya kuota tidak terpakai tiap kali halaman dibuka. */
    public function bacaan(Request $request, LacakLevel $lacak, PengaturanAi $ai, KlasifikasiAi $klasifikasi): RedirectResponse
    {
        abort_unless(LacakLevel::bolehLihat($request->user()), 403);
        $hari = $this->hari($request);
        $konfigurasi = $ai->aktif();
        $data = $lacak->ringkasan(now()->subDays($hari));
        $teks = $konfigurasi === null ? null : $klasifikasi->bacaKeputusan($konfigurasi, [
            'periode_hari' => $hari,
            'total' => $data['total'],
            'per_polda' => array_values(array_filter($data['polda'], fn (array $p) => array_sum(array_slice($p, 1)) > 0)),
            'alert_diperkirakan_naik' => array_map(fn (array $n) => [
                'judul' => mb_substr((string) $n['judul'], 0, 120), 'polda' => $n['polda'], 'level_kini' => $n['isu']->level->value,
                'ke_level' => $n['ke']->value, 'dalam_jam' => $n['jam'], 'laju_skor_per_jam' => $n['per_jam'],
            ], $data['naik']),
        ]);
        if ($teks === null || trim($teks) === '') {
            return back()->with('status', 'Penjelasan Autonomus belum bisa dibuat. Mesinnya mati, kuotanya habis, atau gagal. Angka di halaman tetap berlaku.');
        }
        Cache::put("keputusan.bacaan.v2.{$hari}", ['teks' => trim($teks), 'pada' => now()->toIso8601String()], now()->addHours(6));

        return back()->with('status', 'Penjelasan Autonomus diperbarui.');
    }

    private function hari(Request $request): int
    {
        return in_array((int) $request->input('hari'), [7, 30, 90], true) ? (int) $request->input('hari') : 30;
    }
}
