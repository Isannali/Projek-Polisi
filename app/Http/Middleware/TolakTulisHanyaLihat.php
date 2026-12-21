<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun yang semua peran aktifnya hanya-lihat (misalnya Kapolri) tidak boleh membuat, mengubah, atau menghapus apa pun.
 * Penjaga di sini menolak semua permintaan selain baca, apa pun pemeriksaan hak di controller. Yang tetap boleh hanya
 * urusan sesi dan akun sendiri: keluar, ganti kata sandi, pilih peran, notifikasi, dan unduh PDF laporan aduan (POST tanpa menyimpan).
 */
class TolakTulisHanyaLihat
{
    private const BOLEH = ['keluar', 'ganti-kata-sandi', 'peran', 'notifikasi/*', 'laporan/aduan.pdf', 'laporan/aduan/postingan', 'api/logout', 'api/ganti-kata-sandi', 'api/notifikasi/*'];

    public function handle(Request $request, Closure $next): Response
    {
        abort_if(! $request->isMethodSafe() && ! $request->is(...self::BOLEH) && $request->user()?->hanyaLihat(),
            403, 'Akun ini hanya untuk melihat. Tidak ada data yang diubah.');

        return $next($request);
    }
}
