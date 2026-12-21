<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Tujuan setelah masuk atau memilih peran: tautan yang dibuka sebelum masuk dibuka lagi, selain itu halaman awal.
     * Topik polos (/topik, alamat lamanya /dasbor) dulu halaman awal dan tempat sesi paling sering habis, jadi dihitung
     * sebagai halaman awal; Topik dengan filter tetap dibuka lagi.
     */
    protected function tujuanSetelahMasuk(Request $request): RedirectResponse
    {
        $tertunda = parse_url((string) $request->session()->get('url.intended'));
        if (in_array($tertunda['path'] ?? '', ['/topik', '/dasbor'], true) && empty($tertunda['query'])) {
            $request->session()->forget('url.intended');
        }

        return redirect()->intended($request->user()->halamanAwal());
    }
}
