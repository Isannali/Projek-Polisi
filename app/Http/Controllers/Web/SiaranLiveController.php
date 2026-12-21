<?php

namespace App\Http\Controllers\Web;

use App\Enums\PeranKode;
use App\Http\Controllers\Controller;
use App\Models\Pengaturan;
use App\Models\SiaranLive;
use App\Services\Audit\AuditLogger;
use App\Services\Ingesti\PantauLive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SiaranLiveController extends Controller
{
    public function index(Request $request): View
    {
        return view('live.index', [
            'siaran' => SiaranLive::query()->orderByRaw('selesai_pada is null desc')->orderByDesc('terakhir_pada')->limit(50)->get(),
            'akun' => PantauLive::daftarAkun(),
            'bolehAtur' => $request->user()->punyaPeran(PeranKode::SuperAdmin),
        ]);
    }

    public function simpanAkun(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->punyaPeran(PeranKode::SuperAdmin), 403);
        $data = $request->validate(['akun' => ['nullable', 'string', 'max:50000']]);

        $daftar = [];
        foreach (preg_split('/\s+/', trim((string) ($data['akun'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) as $tautan) {
            $a = PantauLive::bacaTautan($tautan);
            if ($a === null) {
                throw ValidationException::withMessages(['akun' => "\"{$tautan}\" bukan tautan profil TikTok atau kanal YouTube."]);
            }
            $daftar[$a['platform'].$a['akun']] = $a;
        }

        $sebelum = PantauLive::daftarAkun();
        Pengaturan::updateOrCreate(['kunci' => PantauLive::KUNCI], ['nilai' => ['daftar' => array_values($daftar)], 'diubah_oleh' => $request->user()->id]);
        $audit->catat($request->user(), 'live.akun.ubah', 'pengaturan', null,
            ['akun' => array_column($sebelum, 'tautan')], ['akun' => array_column($daftar, 'tautan')]);
        // Akun yang tidak lagi dipantau tidak boleh tertinggal berstatus sedang live.
        SiaranLive::whereNull('selesai_pada')->whereNotIn('akun', array_column($daftar, 'akun'))->update(['selesai_pada' => now()]);

        return redirect('/live')->with('status', 'Daftar akun live disimpan.');
    }
}
