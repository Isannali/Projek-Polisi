<?php

use App\Console\Commands\CekKesehatanCommand;
use App\Console\Commands\EskalasiOtomatisCommand;
use App\Console\Commands\IngestKontenCommand;
use App\Console\Commands\RetensiKontenCommand;
use App\Console\Commands\SnapshotPemakaianApifyCommand;
use App\Console\Commands\SlaPengingatCommand;
use App\Services\Ingesti\JadwalApify;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Cache;

if (config('ews.sumber.driver') === 'apify') {
    Schedule::command(IngestKontenCommand::class, ['--rutin', '--manual'])
        ->everyMinute()
        ->when(fn () => Cache::has(IngestKontenCommand::KUNCI_MANUAL))
        ->withoutOverlapping(60)
        ->runInBackground();
    Schedule::command(IngestKontenCommand::class, ['--historis'])
        ->everyMinute()
        ->when(fn () => Cache::has(IngestKontenCommand::KUNCI_HISTORIS))
        ->withoutOverlapping(120)
        ->runInBackground();
    Schedule::command(SnapshotPemakaianApifyCommand::class)
        ->cron('10 * * * *')
        ->timezone('Asia/Jakarta')
        ->withoutOverlapping(50);
    // Diperiksa tiap menit, bukan hanya di menit ke-15: tick yang terlewat karena scheduler sedang diganti saat deploy
    // dikejar di menit berikutnya. Slot (menit ke-15 WIB) yang sudah dicoba tidak diulang.
    Schedule::command(IngestKontenCommand::class, ['--rutin', '--terjadwal'])
        ->everyMinute()
        ->when(fn () => ($slot = app(JadwalApify::class)->slotSaatIni()) !== null && Cache::get('ews.ingest.rutin.slot.dicoba') !== $slot)
        ->withoutOverlapping(180)
        // Di latar: siklus bisa berjalan puluhan menit, dan tanpa ini pengingat tiket, eskalasi, dan cek kesehatan
        // di menit yang sama (menit ke-15) baru jalan setelah siklus selesai.
        ->runInBackground();
    // Postingan yang masuk saat Autonomus tidak tersedia dinilai begitu tersedia lagi; kuota harian tetap berlaku.
    Schedule::command(\App\Console\Commands\KlasifikasiUlangCommand::class, ['--menunggu', '--jalankan', '--hari=7', '--maks=100'])->hourlyAt(25)->withoutOverlapping(50)->runInBackground();
    // Tanda perlu ditangani Polri yang masih kosong (postingan sebelum 9 Des 2026, atau yang dinilai penyaring CNN saat Autonomus gagal)
    // diisi susulan, supaya Data Potensi Viral tidak tertahan "Belum dinilai". Dua hari cukup: perkiraan viral hanya 12 jam ke depan.
    Schedule::command(\App\Console\Commands\KlasifikasiUlangCommand::class, ['--perlu-polri', '--jalankan', '--hari=2', '--maks=100'])->hourlyAt(55)->withoutOverlapping(50)->runInBackground();
    // Cek ulang netral/positif yang berisiko (perlu ditangani Polri, kata berisiko, ramai): hanya postingan hari ini, sekali per postingan.
    Schedule::command(\App\Console\Commands\KlasifikasiUlangCommand::class, ['--berisiko', '--jalankan', '--maks=50'])->hourlyAt(35)->withoutOverlapping(50)->runInBackground();
    Schedule::command(\App\Console\Commands\PantauViralCommand::class)->hourlyAt(40)->withoutOverlapping(30)->runInBackground();
    // Tanpa akun di halaman /live perintah ini langsung selesai tanpa biaya.
    Schedule::command(\App\Console\Commands\PantauLiveCommand::class)->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
} else {
    Schedule::command(IngestKontenCommand::class)->cron('0 */'.config('ews.interval_jam').' * * *');
}

// Pengingat batas waktu tiket setiap 15 menit.
Schedule::command(SlaPengingatCommand::class)->everyFifteenMinutes();

// Pengingat dan eskalasi otomatis setiap 15 menit (rantai eskalasi, PRD revisi bagian 3.2).
Schedule::command(EskalasiOtomatisCommand::class)->everyFifteenMinutes();

// Pemeriksaan kesehatan pengambilan konten dan antrean setiap 15 menit; peringatan ke Super Admin.
Schedule::command(CekKesehatanCommand::class)->everyFifteenMinutes();

// Retensi konten setiap malam; tidak berbuat apa-apa bila parameter retensi_aktif nonaktif.
Schedule::command(RetensiKontenCommand::class)->dailyAt('02:00');

// Laporan pagi: perintahnya sendiri menahan sebelum 05.00 WIB dan memastikan sekali sehari.
Schedule::command(\App\Console\Commands\LaporanPagiCommand::class)->everyThirtyMinutes();

// Membuat pasangan kunci VAPID untuk Web Push. Salin hasilnya ke .env (sekali per lingkungan).
Artisan::command('webpush:kunci', function () {
    $kunci = \Minishlink\WebPush\VAPID::createVapidKeys();
    $this->line('WEBPUSH_PUBLIC_KEY='.$kunci['publicKey']);
    $this->line('WEBPUSH_PRIVATE_KEY='.$kunci['privateKey']);
})->purpose('Buat kunci VAPID untuk notifikasi Web Push');
