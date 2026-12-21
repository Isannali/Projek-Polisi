<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun dengan kata sandi awal hanya boleh mengganti kata sandi sebelum memakai layanan lain.
 * Web diarahkan ke halaman ganti kata sandi; API menjawab 403.
 */
class PastikanSandiDiganti
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->harus_ganti_sandi) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Ganti kata sandi terlebih dahulu.'], 403);
            }

            return redirect('/ganti-kata-sandi');
        }

        return $next($request);
    }
}
