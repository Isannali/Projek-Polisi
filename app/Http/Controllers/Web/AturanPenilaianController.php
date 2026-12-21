<?php

namespace App\Http\Controllers\Web;

use App\Enums\Hak;
use App\Http\Controllers\Controller;
use App\Models\Isu;
use App\Models\KpiLedger;
use App\Services\Ingesti\KlasifikasiAi;
use App\Services\Ingesti\PengaturanAi;
use App\Services\Keputusan\LacakLevel;
use App\Services\Keputusan\Saw;
use App\Services\Konfigurasi\ParameterService;
use App\Services\Tiket\PoinRespons;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Sistem › Poin & tiket (tabel poin, hasil penanganan) dan bobot urutan di Sistem › Alert; berlaku untuk semua Polda. */
class AturanPenilaianController extends Controller
{
    public function index(Request $request, ParameterService $parameter, PengaturanAi $ai)
    {
        abort_unless($request->user()->punyaHak(Hak::AdminParameter), 403, 'Peran Anda tidak punya hak akses ke bagian ini.');

        return view('admin.aturan-penilaian', [
            'poin' => $parameter->aturan('poin'),
            'hasil' => $parameter->aturan('hasil'),
            'aiAktif' => $ai->aktif() !== null,
            'saran' => session('saran_aturan'),
        ]);
    }

    public function simpan(Request $request, string $jenis, ParameterService $parameter): RedirectResponse
    {
        abort_unless($request->user()->punyaHak(Hak::AdminParameter), 403, 'Peran Anda tidak punya hak akses ke bagian ini.');
        try {
            $parameter->ubahAturan($request->user(), $jenis, $request->input($jenis));
        } catch (DomainException $e) {
            return redirect($this->halaman($jenis))->withInput()->withErrors([$jenis => $e->getMessage()]);
        }

        return redirect($this->halaman($jenis))->with('status', 'Setelan disimpan dan langsung berlaku untuk semua Polda.');
    }

    /** Hitung dampak usulan tanpa menyimpan, lalu minta autonomus menilainya. Angka dampak tetap ada saat mesin mati. */
    public function saran(Request $request, string $jenis, ParameterService $parameter, PengaturanAi $ai, KlasifikasiAi $klasifikasi): RedirectResponse
    {
        abort_unless($request->user()->punyaHak(Hak::AdminParameter), 403, 'Peran Anda tidak punya hak akses ke bagian ini.');
        try {
            $usulan = $parameter->validasiAturan($jenis, $request->input($jenis));
        } catch (DomainException $e) {
            return redirect($this->halaman($jenis))->withInput()->withErrors([$jenis => $e->getMessage()]);
        }
        $ukur = match ($jenis) {
            'urutan' => fn () => array_map(fn (array $b) => $b['isu']->id, app(Saw::class)->alert(Isu::query(), 10)),
            'poin' => function () {
                // Hanya baris penutupan: baris 'dialihkan' selalu berpoin penalti, berapa pun durasinya.
                $poin = KpiLedger::query()->where('jenis', 'poin')->where('waktu', '>=', now()->subDays(30))->pluck('durasi_detik')->map(fn ($d) => app(PoinRespons::class)->poinDasar((int) $d));

                return ['Tiket ditutup 30 hari terakhir' => $poin->count(), 'Jumlah poin respons, tanpa bonus' => (int) $poin->sum(), 'Tiket berpoin minus' => $poin->filter(fn (int $p) => $p < 0)->count()];
            },
            'hasil' => fn () => collect(app(LacakLevel::class)->ringkasan(now()->subDays(30))['total'])->only(['berhasil', 'gagal', 'dimaklumi', 'netral'])
                ->mapWithKeys(fn (int $n, string $k) => [['berhasil' => 'Berhasil', 'gagal' => 'Gagal', 'dimaklumi' => 'Dimaklumi', 'netral' => 'Tidak dihitung'][$k].', 30 hari terakhir' => $n])->all(),
        };
        // Kedua kolom dihitung dengan cara yang sama: satu aturan dipakai pada semua data, supaya sebanding.
        $sebelum = $parameter->denganAturan($jenis, $parameter->aturan($jenis), $ukur);
        $sesudah = $parameter->denganAturan($jenis, $usulan, $ukur);
        if ($jenis === 'urutan') {
            $ganti = count(array_diff($sesudah, $sebelum));
            [$sebelum, $sesudah] = [
                ['Sentimen di 10 teratas' => count($sebelum), 'Sentimen baru yang masuk 10 teratas' => 0, 'Urutan pertama' => 'tetap'],
                ['Sentimen di 10 teratas' => count($sesudah), 'Sentimen baru yang masuk 10 teratas' => $ganti, 'Urutan pertama' => ($sesudah[0] ?? null) === ($sebelum[0] ?? null) ? 'tetap' : 'berganti'],
            ];
        }
        $sekarang = $parameter->aturan($jenis);
        $konfigurasi = $usulan == $sekarang ? null : $ai->aktif();

        return redirect($this->halaman($jenis))->withInput()->with('saran_aturan', [
            'jenis' => $jenis, 'sama' => $usulan == $sekarang, 'sebelum' => $sebelum, 'sesudah' => $sesudah, 'ai_aktif' => $ai->aktif() !== null,
            'teks' => $konfigurasi === null ? null : $klasifikasi->saranAturan($konfigurasi, $jenis, ['sekarang' => $sekarang, 'usulan' => $usulan, 'dampak_sekarang' => $sebelum, 'dampak_usulan' => $sesudah]),
        ]);
    }

    /** Bobot urutan tampil di Sistem › Alert langkah 3; tabel poin dan hasil penanganan di Sistem › Poin & tiket. */
    private function halaman(string $jenis): string
    {
        return $jenis === 'urutan' ? '/admin/parameter#langkah-3' : "/admin/aturan#at-{$jenis}";
    }
}
