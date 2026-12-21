<?php

namespace App\Http\Middleware;

use App\Enums\Hak;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Tolak halaman yang haknya tidak dimiliki, jadi menu tersembunyi juga tidak bisa dibuka lewat alamat. */
class PastikanHak
{
    public function handle(Request $request, Closure $next, string $hak): Response
    {
        abort_unless($request->user()?->punyaHak(Hak::from($hak)), 403, 'Peran Anda tidak punya hak akses ke halaman ini.');

        return $next($request);
    }
}
