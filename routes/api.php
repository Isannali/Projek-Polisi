<?php

use App\Http\Controllers\Api\AduanController;
use App\Http\Controllers\Api\AdminPenggunaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CronController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EksporController;
use App\Http\Controllers\Api\HoaksController;
use App\Http\Controllers\Api\IsuController;
use App\Http\Controllers\Api\KonfigurasiController;
use App\Http\Controllers\Api\NotifikasiController;
use App\Http\Controllers\Api\PetaController;
use App\Http\Controllers\Api\RekapController;
use App\Http\Controllers\Api\SehatController;
use App\Http\Controllers\Api\TiketController;
use App\Http\Controllers\Api\WaWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:masuk');
Route::post('/complaints', [AduanController::class, 'simpan'])->middleware('throttle:20,1');
Route::post('/wa/masuk', [WaWebhookController::class, 'masuk'])->middleware('throttle:120,1');
// Pemicu pengambilan per jam dari luar; dijaga SENLERT_CRON_SECRET lewat header Authorization: Bearer.
Route::post('/cron/ingest', [CronController::class, 'ingest'])->middleware('throttle:12,1');
// Pemantau dari luar (UptimeRobot): 503 bila putaran pengambilan terjadwal gagal beruntun atau terlalu lama tidak berhasil.
Route::get('/sehat/pengambilan', [SehatController::class, 'pengambilan'])->middleware('throttle:30,1');
Route::post('/login/verifikasi', [AuthController::class, 'verifikasiOtp'])->middleware('throttle:masuk');

Route::middleware(['auth:sanctum', 'akun.aktif', 'hanya.lihat'])->group(function () {
    // Tanpa pemeriksaan kata sandi awal: masuk, keluar, dan ganti kata sandi.
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/ganti-kata-sandi', [AuthController::class, 'gantiKataSandi']);

    Route::middleware('sandi.diganti')->group(function () {
        Route::get('/isu', [IsuController::class, 'index'])->middleware('hak:menu.isu');
        Route::get('/isu/antrean', [IsuController::class, 'antrean']);
        Route::post('/isu/{id}/early-warning', [IsuController::class, 'earlyWarning'])->whereNumber('id');
        Route::post('/isu/{id}/tidak-relevan', [IsuController::class, 'tidakRelevan'])->whereNumber('id');

        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/peta', [PetaController::class, 'index'])->middleware('hak:menu.peta');

        Route::get('/ekspor/tiket.xlsx', [EksporController::class, 'tiket']);
        Route::get('/ekspor/isu.xlsx', [EksporController::class, 'isu'])->middleware('hak:menu.isu');

        Route::get('/notifikasi', [NotifikasiController::class, 'index']);
        Route::post('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua']);
        Route::post('/notifikasi/{id}/baca', [NotifikasiController::class, 'baca']);

        Route::post('/rekap/{periode}', [RekapController::class, 'buat'])->where('periode', '\d{4}-\d{2}');
        Route::get('/rekap/{periode}/unduh', [RekapController::class, 'unduh'])->where('periode', '\d{4}-\d{2}');

        Route::get('/tiket', [TiketController::class, 'index']);
        Route::post('/tiket', [TiketController::class, 'store']);
        Route::get('/tiket/{id}', [TiketController::class, 'show'])->whereNumber('id');
        Route::post('/tiket/{id}/status', [TiketController::class, 'status'])->whereNumber('id');
        Route::post('/tiket/{id}/teruskan-polres', [TiketController::class, 'teruskanPolres'])->whereNumber('id');
        Route::post('/tiket/{id}/kembalikan-polda', [TiketController::class, 'kembalikanKePolda'])->whereNumber('id');
        Route::post('/tiket/{id}/kolaborasi-media', [TiketController::class, 'kolaborasiMedia'])->whereNumber('id');
        Route::post('/tiket/{id}/komentar', [TiketController::class, 'komentar'])->whereNumber('id');
        Route::post('/tiket/{id}/bukti', [TiketController::class, 'bukti'])->whereNumber('id');
        Route::post('/tiket/{id}/bukti-berkas', [TiketController::class, 'buktiBerkas'])->whereNumber('id');
        Route::get('/tiket/{id}/bukti/{bukti}/berkas', [TiketController::class, 'unduhBukti'])->whereNumber(['id', 'bukti']);
        Route::post('/tiket/{id}/hasil-cek', [TiketController::class, 'hasilCek'])->whereNumber('id');

        Route::get('/hoaks/{id}/flyer.png', [HoaksController::class, 'flyerPng'])->whereNumber('id');

        Route::put('/admin/konfigurasi/kata-kunci', [KonfigurasiController::class, 'kataKunci']);
        Route::get('/admin/konfigurasi/kamus-slang', [KonfigurasiController::class, 'kamusSlang']);
        Route::put('/admin/konfigurasi/kamus-slang', [KonfigurasiController::class, 'ubahKamusSlang']);
        Route::put('/admin/konfigurasi/ambang', [KonfigurasiController::class, 'ambang']);

        Route::post('/admin/pengguna', [AdminPenggunaController::class, 'store']);
        Route::patch('/admin/pengguna/{id}/aktif', [AdminPenggunaController::class, 'aktif'])->whereNumber('id');
        Route::post('/admin/pengguna/{id}/peran', [AdminPenggunaController::class, 'tambahPeran'])->whereNumber('id');
        Route::delete('/admin/pengguna/{id}/peran/{penugasan}', [AdminPenggunaController::class, 'hapusPeran'])->whereNumber(['id', 'penugasan']);
    });
});
