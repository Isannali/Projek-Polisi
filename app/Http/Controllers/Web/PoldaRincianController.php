<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Satuan;

class PoldaRincianController extends Controller
{
    /** Rincian satu Polda: angka Polda sendiri dan tiap Polres di bawahnya (hitungan sama dengan dasborKapolri). */
    public function show(int $id)
    {
        if (! config('ews.pimpinan_tampil')) {
            return redirect('/ringkasan');
        }
        $polda = Satuan::query()->findOrFail($id, ['id', 'nama', 'path', 'jenis']);
        abort_unless($polda->jenis === 'polda', 404);

        $polres = Satuan::query()->where('path', 'like', $polda->path.'%')->where('id', '!=', $polda->id)
            ->whereIn('jenis', ['polres', 'polresta', 'polrestabes'])->where('aktif', true)
            ->orderBy('nama')->get(['id', 'nama', 'path']);
        $angka = Satuan::angkaBerjenjang([$polda->id, ...$polres->modelKeys()]);
        $hitung = fn (Satuan $satuan): array => ['id' => $satuan->id, 'nama' => $satuan->nama, ...$angka[$satuan->id]];
        $polres = $polres->map($hitung)
            ->sortBy([['terlambat', 'desc'], ['tiket_aktif', 'desc'], ['isu_prioritas', 'desc'], ['nama', 'asc']])->values();

        return view('kapolri-polda', ['polda' => $polda, 'ringkas' => $hitung($polda), 'polres' => $polres]);
    }
}
