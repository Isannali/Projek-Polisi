<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'akun.aktif' => \App\Http\Middleware\PastikanAkunAktif::class,
            'hak' => \App\Http\Middleware\PastikanHak::class,
            'sandi.diganti' => \App\Http\Middleware\PastikanSandiDiganti::class,
            'hanya.lihat' => \App\Http\Middleware\TolakTulisHanyaLihat::class,
        ]);
        // Aplikasi hanya terjangkau lewat proxy (Caddy), jadi IP klien dan skema HTTPS dibaca dari header proxy.
        // Tanpa ini batas percobaan masuk dihitung untuk satu IP proxy bersama dan HSTS tidak pernah terkirim.
        $middleware->trustProxies(at: '*');
        $middleware->append(\App\Http\Middleware\HeaderKeamanan::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\WajibPilihPeran::class);
        $middleware->redirectGuestsTo('/masuk');
        // Pengguna yang sudah masuk diarahkan ke halaman awalnya (Ringkasan).
        $middleware->redirectUsersTo(fn (\Illuminate\Http\Request $request) => $request->user()?->halamanAwal() ?? '/ringkasan');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Hitungan galat per jam untuk peringatan ke Super Admin (ews:cek-kesehatan).
        $exceptions->report(function (\Throwable $e): void {
            \App\Support\PencatatGalat::catat($e);
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Scrap Now: penjaga duplikat ada di kunci cache; batas laju hanya pengaman, jadi jawabannya pesan, bukan halaman 429 mentah.
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, Request $request) {
            if ($request->routeIs('pengaturan.scrap-now', 'isu.scrap-now') && ! $request->expectsJson()) {
                $detik = (int) ($e->getHeaders()['Retry-After'] ?? 60);

                return back(fallback: '/topik')->with('galat', "Terlalu sering menekan Scrap Now. Coba lagi dalam {$detik} detik.");
            }
        });
        // Di permintaan web/API pelanggaran aturan bisnis sudah dijawab dengan pesan ke pengguna, jadi di log cukup INFO
        // supaya ERROR berarti gangguan sungguhan. Di perintah dan job tetap ERROR.
        if (! app()->runningInConsole()) {
            $exceptions->level(\DomainException::class, \Psr\Log\LogLevel::INFO);
        }
        // Pelanggaran aturan bisnis (transisi, bukti, validator) dijawab 422 untuk API.
        $exceptions->render(function (\DomainException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            // Web: kirim ganda atau didahului pengguna lain, kembali dengan pesan, bukan 500.
            return back()->with('galat', $e->getMessage());
        });
    })
    ->create();
