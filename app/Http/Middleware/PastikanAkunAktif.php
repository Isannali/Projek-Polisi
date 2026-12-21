<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun yang dinonaktifkan langsung kehilangan akses, termasuk sesi web yang sudah masuk.
 */
class PastikanAkunAktif
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->aktif) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'Akun tidak aktif.'], 401);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/masuk')->withErrors(['login' => 'Akun tidak aktif.']);
        }

        return $next($request);
    }
}
