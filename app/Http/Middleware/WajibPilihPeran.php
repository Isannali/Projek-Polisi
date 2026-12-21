<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun dengan dua peran aktif atau lebih harus memilih satu peran untuk sesi web sebelum memakai layanan,
 * supaya hak dan cakupan semua peran tidak menumpuk. API (token) tidak melewati middleware ini.
 */
class WajibPilihPeran
{
    public function handle(Request $request, Closure $next): Response
    {
        $pengguna = $request->user();

        if (! $pengguna || $request->expectsJson() || ! $request->acceptsHtml()
            || $request->is('peran', 'keluar', 'masuk*', 'ganti-kata-sandi', 'p/*', 'pantau/*', 'assets/*', 'up')) {
            return $next($request);
        }

        if ($pengguna->penugasanAktif()->count() < 2 || $pengguna->penugasanDipakai()) {
            return $next($request);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect('/peran')->with('perlu_peran', true);
    }
}
