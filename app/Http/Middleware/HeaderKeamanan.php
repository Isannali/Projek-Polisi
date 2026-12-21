<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua jawaban aplikasi: tolak pembingkaian (clickjacking), larang tebakan
 * jenis isi, dan batasi alamat rujukan yang dikirim ke situs lain.
 */
class HeaderKeamanan
{
    public function handle(Request $request, Closure $next): Response
    {
        $jawaban = $next($request);
        // PDF laporan harian dan bulanan dipratinjau di halaman Laporan lewat iframe: hanya boleh dibingkai situs sendiri.
        $bingkaiSendiri = $request->routeIs('laporan.bulanan', 'laporan.aduan');

        $jawaban->headers->set('X-Frame-Options', $bingkaiSendiri ? 'SAMEORIGIN' : 'DENY');
        $jawaban->headers->set('X-Content-Type-Options', 'nosniff');
        $jawaban->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $jawaban->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        // HSTS hanya lewat HTTPS; tanpa preload supaya dapat ditarik kembali.
        if ($request->isSecure()) {
            $jawaban->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // shortcut: halaman masih memakai skrip dan gaya inline, jadi script-src dan style-src mengizinkan
        // 'unsafe-inline'. Ketatkan dengan nonce bila inline sudah dipindah ke berkas.
        $jawaban->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline'",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' https://fonts.gstatic.com data:",
            "img-src 'self' data: blob: https:",
            "connect-src 'self'",
            $bingkaiSendiri ? "frame-ancestors 'self'" : "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ]));

        // Alamat link penanganan memuat token: jangan dibocorkan, disimpan, atau diindeks.
        if ($request->is('p/*')) {
            $jawaban->headers->set('Referrer-Policy', 'no-referrer');
            $jawaban->headers->set('Cache-Control', 'no-store, private');
            $jawaban->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $jawaban;
    }
}
