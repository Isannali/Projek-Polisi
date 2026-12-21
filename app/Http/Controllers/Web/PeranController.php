<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Pilih peran untuk sesi web (layar "Pilih peran" di desain, PRD bagian 4). */
class PeranController extends Controller
{
    public function form(Request $request)
    {
        return view('peran', [
            'tugas' => $request->user()->penugasanAktif(),
            'dipilih' => $request->user()->penugasanDipakai()?->id,
        ]);
    }

    public function pilih(Request $request): RedirectResponse
    {
        $data = $request->validate(['penugasan_id' => ['required', 'integer']]);

        $tugas = $request->user()->penugasanAktif()->firstWhere('id', $data['penugasan_id']);
        abort_unless($tugas, 404);

        $request->session()->put('penugasan_aktif', $tugas->id);

        return $this->tujuanSetelahMasuk($request)->with('status', 'Peran aktif sekarang: '.$tugas->peran->nama.' · Wilayah: '.$tugas->cakupan->nama);
    }
}
