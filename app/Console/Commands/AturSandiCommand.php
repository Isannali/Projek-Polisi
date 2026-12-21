<?php

namespace App\Console\Commands;

use App\Models\Pengguna;
use App\Services\Audit\AuditLogger;
use Database\Seeders\AkunLokalSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Atur ulang kata sandi akun asli. Sandi acak, hanya tampil sekali di terminal pemegang akses server.
 * Akun uji (@senlert.test) dikelola ews:akun-uji dan tidak disentuh di sini.
 */
class AturSandiCommand extends Command
{
    protected $signature = 'ews:atur-sandi
        {email?* : Email akun yang diatur ulang}
        {--semua : Seluruh akun asli yang aktif}
        {--sandi-tetap : Ketik satu sandi untuk semua akun yang dipilih, bukan sandi acak}
        {--tanpa-ganti : Pemilik tidak diwajibkan mengganti sandi saat masuk}';

    protected $description = 'Atur ulang kata sandi akun asli; sandi baru ditampilkan sekali.';

    public function handle(AuditLogger $audit): int
    {
        $email = array_map('strtolower', (array) $this->argument('email'));

        if (! $email && ! $this->option('semua')) {
            $this->error('Sebutkan email akun, atau pakai --semua.');

            return self::FAILURE;
        }

        $akun = Pengguna::where('email', 'not like', '%@senlert.test')
            ->when($email, fn ($q) => $q->whereIn('email', $email), fn ($q) => $q->where('aktif', true))
            ->orderBy('email')->get();

        if ($tak = array_diff($email, $akun->pluck('email')->all())) {
            $this->error('Tidak ditemukan atau akun uji: '.implode(', ', $tak).'. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        $db = DB::connection();
        $this->warn('Database tujuan: '.$db->getDriverName().' '.$db->getConfig('host').' / '.$db->getDatabaseName());

        $tetap = null;

        if ($this->option('sandi-tetap')) {
            $tetap = (string) $this->secret('Kata sandi tetap (minimal 10 karakter)');

            $galat = match (true) {
                mb_strlen($tetap) < 10 => 'Kata sandi minimal 10 karakter.',
                $tetap === AkunLokalSeeder::SANDI => 'Sandi lokal tertulis di repo, jangan dipakai di sini.',
                $tetap !== $this->secret('Ulangi kata sandi') => 'Ulangan kata sandi tidak sama.',
                default => null,
            };

            if ($galat !== null) {
                $this->error($galat.' Tidak ada yang diubah.');

                return self::FAILURE;
            }
        }

        if (! $this->confirm("Atur ulang sandi {$akun->count()} akun? Sesi dan token lama akan dicabut.")) {
            $this->info('Dibatalkan. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        $baris = DB::transaction(fn () => $akun->map(function (Pengguna $pengguna) use ($audit, $tetap) {
            // Tanpa simbol, supaya tidak rusak oleh pemformat konsol dan mudah disalin.
            $sandi = $tetap ?? Str::password(16, symbols: false);
            $pengguna->update([
                'password' => $sandi, 'aktif' => true, 'harus_ganti_sandi' => ! $this->option('tanpa-ganti'),
                'gagal_login' => 0, 'terkunci_sampai' => null,
            ]);
            $pengguna->tokens()->delete();
            DB::table(config('session.table'))->where('user_id', $pengguna->id)->delete();
            $audit->catat(null, 'akun.sandi_atur', 'pengguna', $pengguna->id, null, ['email' => $pengguna->email]);

            return [$pengguna->email, $tetap ? '(yang Anda ketik)' : $sandi];
        })->all());

        $this->table(['Email', 'Kata sandi'], $baris);
        $this->warn($tetap
            ? 'Satu sandi untuk banyak akun: bila bocor, semuanya terbuka. Ganti setelah selesai menguji.'
            : 'Sandi hanya ditampilkan sekali. Bagikan lewat jalur aman, bukan chat atau berkas di repo.');

        return self::SUCCESS;
    }
}
