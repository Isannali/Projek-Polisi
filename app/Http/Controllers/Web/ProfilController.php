<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Support\Zona;

class ProfilController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function perbarui(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:120'],
            'zona_waktu' => ['sometimes', 'string', Rule::in(array_keys(Zona::PILIHAN))],
        ]);
        $pengguna = $request->user();

        if (isset($data['zona_waktu']) && $data['zona_waktu'] !== $pengguna->zona_waktu) {
            $pengguna->update(['zona_waktu' => $data['zona_waktu']]);
        }
        $namaSebelum = $pengguna->nama;
        $namaSesudah = trim($data['nama']);

        if ($namaSebelum === $namaSesudah) {
            return back()->with('status', 'Profil diperbarui.');
        }

        DB::transaction(function () use ($pengguna, $namaSebelum, $namaSesudah) {
            $pengguna->update(['nama' => $namaSesudah]);
            $this->audit->catat($pengguna, 'profil.ubah_nama', 'pengguna', $pengguna->id,
                ['nama' => $namaSebelum], ['nama' => $namaSesudah]);
        });

        return back()->with('status', 'Nama profil diperbarui.');
    }
}
