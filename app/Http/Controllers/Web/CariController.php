<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Enums\Hak;
use App\Services\Wilayah\CakupanTiket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CariController extends Controller
{
    public function __invoke(Request $request, CakupanTiket $cakupan): View
    {
        $input = $request->validate(['q' => ['nullable', 'string', 'max:120']]);
        $q = trim($input['q'] ?? '');
        $pengguna = $request->user();
        $hasil = [];

        if ($q !== '') {
            if ($cakupan->bisaMelihatTiket($pengguna)) {
                $hasil['Tiket'] = $cakupan->tiket($pengguna)
                    ->where(fn (Builder $query) => $query->whereMengandung('nomor', $q)->orWhereMengandung('ringkasan', $q))
                    ->latest('id')->limit(8)->get(['id', 'nomor', 'ringkasan'])
                    ->map(fn ($item) => [$item->nomor, $item->ringkasan, '/tiket/'.$item->id]);
            }

            // Hasil mengikuti hak menu tujuannya (Antrean alert dan Sebaran wilayah), supaya tidak ada tautan yang berujung 403.
            if ($pengguna->punyaHak(Hak::MenuAlarm)) {
                $hasil['Data & headline'] = $cakupan->isu($pengguna)
                    // Tiap kata dicari sendiri, urutan bebas; juga mencari teks dan akun postingan.
                    ->where(function (Builder $query) use ($q) {
                        foreach (preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) as $kata) {
                            $query->where(fn (Builder $x) => $x->whereMengandung('ringkasan', $kata)
                                ->orWhereHas('kataKunci', fn (Builder $k) => $k->whereMengandung('kata', $kata))
                                ->orWhereHas('mention.sumber', fn ($s) => $s->whereMengandung('teks', $kata)->orWhereMengandung('akun', $kata)));
                        }
                    })
                    ->orderByDesc('skor')->orderByDesc('id')->limit(8)->get(['id', 'ringkasan', 'level'])
                    ->map(fn ($item) => [$item->ringkasan, $item->level->label(), '/alarm?id='.$item->id]);
            }

            if (config('ews.aduan_tampil') && $pengguna->punyaHak(Hak::AduanKelola)) {
                $hasil['Aduan'] = app(\App\Services\Aduan\AduanService::class)->antrean($pengguna)
                    ->where(fn (Builder $query) => $query->whereMengandung('kode', $q)->orWhereMengandung('isi', $q))
                    ->latest('id')->limit(8)->get(['id', 'kode', 'isi'])
                    ->map(fn ($item) => [$item->kode, \Illuminate\Support\Str::limit($item->isi, 80), '/aduan?id='.$item->id]);
            }

            if ($pengguna->punyaHak(Hak::MenuPeta)) {
                $hasil['Wilayah'] = $cakupan->satuan($pengguna)
                    ->where(fn (Builder $query) => $query->whereMengandung('nama', $q)->orWhereMengandung('kode', $q))
                    ->orderBy('nama')->limit(8)->get(['id', 'nama', 'kode'])
                    ->map(fn ($item) => [$item->nama, $item->kode, '/peta/rincian/satuan?satuan='.$item->id]);
            }
        }

        return view('cari', compact('q', 'hasil'));
    }
}
