<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\WaNomor;
use App\Models\WaPesan;
use App\Services\Audit\AuditLogger;
use App\Services\Wilayah\CakupanTiket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** WA Center: pendaftaran nomor WA satuan dan penautan pesan masuk ke tiket. Pengiriman keluar tidak ada. */
class WaCenterController extends Controller
{
    /** Galat pendaftaran kembali ke formulirnya di bagian WA Center. */
    private const FORM_DAFTAR = '/spkt#spkt-wa-daftar';

    public function __construct(private readonly CakupanTiket $cakupan, private readonly AuditLogger $audit) {}

    public function daftar(Request $request): RedirectResponse
    {
        abort_unless($this->cakupan->bolehKelolaWa($request->user()), 403, 'Hanya Super Admin, Command Center (Mabes), dan peran Polda yang dapat mendaftarkan nomor WA.');
        try {
            $data = $request->validate([
                'satuan_id' => ['required', 'integer', 'exists:satuan,id'],
                'nomor' => ['required', 'string', 'max:32'],
                'label' => ['nullable', 'string', 'max:80'],
            ]);
        } catch (ValidationException $e) {
            throw $e->redirectTo(self::FORM_DAFTAR);
        }

        // Satuan di luar cakupan pengelolaan (Polda pengguna; Super Admin dan Command Center semua) ditolak.
        abort_unless($this->cakupan->satuanKelolaWa($request->user())->whereKey($data['satuan_id'])->exists(), 403, 'Satuan di luar wilayah Anda.');

        $nomor = WaNomor::normalisasi($data['nomor']);
        if (! $nomor) {
            throw ValidationException::withMessages(['nomor' => 'Nomor WA salah tulis. Contoh: 0812xxxxxxxx.'])->redirectTo(self::FORM_DAFTAR);
        }
        if (WaNomor::where('nomor', $nomor)->exists()) {
            throw ValidationException::withMessages(['nomor' => 'Nomor ini sudah terdaftar.'])->redirectTo(self::FORM_DAFTAR);
        }

        $baru = WaNomor::create(['satuan_id' => $data['satuan_id'], 'nomor' => $nomor, 'label' => $data['label'] ?? null]);
        $this->audit->catat($request->user(), 'wa.nomor_daftar', 'wa_nomor', $baru->id);

        return redirect('/spkt#spkt-wa')->with('status', 'Nomor WA didaftarkan.');
    }

    public function ubahStatus(Request $request, int $id): RedirectResponse
    {
        abort_unless($this->cakupan->bolehKelolaWa($request->user()), 403, 'Hanya Super Admin, Command Center (Mabes), dan peran Polda yang dapat mengubah nomor WA.');
        $nomor = WaNomor::whereIn('satuan_id', $this->cakupan->satuanKelolaWa($request->user())->select('id'))->findOrFail($id);
        $nomor->update(['aktif' => ! $nomor->aktif]);
        $this->audit->catat($request->user(), $nomor->aktif ? 'wa.nomor_aktifkan' : 'wa.nomor_nonaktifkan', 'wa_nomor', $nomor->id);

        return redirect('/spkt#spkt-wa')->with('status', $nomor->aktif ? 'Nomor WA diaktifkan.' : 'Nomor WA dinonaktifkan.');
    }

    /** SPKT mengaitkan pesan yang belum punya tiket secara manual lewat nomor tiket. */
    public function lekatkan(Request $request, int $id): RedirectResponse
    {
        $nomorTiket = strtoupper(trim($request->validate(['nomor_tiket' => ['required', 'string', 'max:60']])['nomor_tiket']));
        $pesan = WaPesan::whereIn('wa_nomor_id', WaNomor::whereIn('satuan_id', $this->cakupan->satuan($request->user())->select('id'))->select('id'))
            ->whereKey($id)->firstOrFail();
        $tiket = $this->cakupan->tiket($request->user())->where('nomor', $nomorTiket)->first();
        if (! $tiket) {
            throw ValidationException::withMessages(['nomor_tiket' => 'Tiket dengan nomor itu tidak ditemukan dalam wilayah Anda.']);
        }

        $pesan->update(['tiket_id' => $tiket->id, 'dilekatkan_oleh' => $request->user()->id]);
        $this->audit->catat($request->user(), 'wa.pesan_lekatkan', 'wa_pesan', $pesan->id, null, ['tiket_id' => $tiket->id]);

        return redirect('/spkt#spkt-wa')->with('status', 'Pesan ditempelkan ke tiket '.$tiket->nomor.'.');
    }
}
