<?php

namespace App\Console\Commands;

use App\Enums\PeranKode;
use App\Models\Pengguna;
use App\Models\PenugasanPeran;
use App\Models\Peran;
use App\Models\Satuan;
use App\Services\Audit\AuditLogger;
use Database\Seeders\AkunLokalSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Akun uji satu per peran, termasuk di produksi. Dijalankan manual oleh pemegang akses database.
 * Kata sandi acak dan hanya ditampilkan sekali, atau tetap dan diketik sendiri lewat --sandi-tetap.
 * Hanya menyentuh akun uji-* di domain senlert.test.
 */
class AkunUjiCommand extends Command
{
    protected $signature = 'ews:akun-uji
        {--polda= : Kode Polda tempat akun uji wilayah dibuat, misalnya METRO-JAYA; Polres diambil dari bawahannya}
        {--sandi-tetap : Ketik sendiri kata sandi tetap, tanpa wajib ganti saat masuk}
        {--nonaktifkan : Nonaktifkan seluruh akun uji}';

    protected $description = 'Buat, atur ulang, atau nonaktifkan akun uji per peran.';

    // Kode peran => tingkat satuan cakupan. Satuan wilayahnya mengikuti --polda, tidak terkunci ke satu Polda.
    private const CAKUPAN = [
        'R1' => 'mabes', 'R2' => 'mabes', 'R3' => 'mabes', 'R4' => 'polda', 'R5' => 'polres',
        'R9' => 'mabes', 'R10' => 'mabes',
    ];

    public function handle(AuditLogger $audit): int
    {
        $nonaktifkan = (bool) $this->option('nonaktifkan');
        $satuan = [];

        if (! $nonaktifkan) {
            $kodePolda = mb_strtoupper(trim((string) $this->option('polda')));
            if ($kodePolda === '') {
                $this->error('Sebutkan Polda tempat akun uji wilayah dibuat: --polda=KODE (misalnya --polda=METRO-JAYA).');

                return self::FAILURE;
            }
            $polda = Satuan::where('jenis', 'polda')->where('kode', $kodePolda)->first();
            $polres = $polda ? Satuan::denganTurunan($polda)->whereIn('jenis', ['polres', 'polresta', 'polrestabes'])->orderBy('id')->first() : null;
            $satuan = [
                'mabes' => Satuan::where('jenis', 'mabes')->orderBy('id')->first(),
                'polda' => $polda,
                'polres' => $polres,
            ];
            if ($kurang = array_keys(array_filter($satuan, fn ($s) => $s === null))) {
                $this->error("Satuan belum ada untuk Polda {$kodePolda}: ".implode(', ', $kurang).'. Lengkapi data satuan dulu atau pilih Polda lain.');

                return self::FAILURE;
            }
        }

        $db = DB::connection();
        $this->warn('Database tujuan: '.$db->getDriverName().' '.$db->getConfig('host').' / '.$db->getDatabaseName());
        $this->line($nonaktifkan
            ? 'Seluruh akun uji akan dinonaktifkan.'
            : count(self::CAKUPAN).' akun uji akan dibuat di '.$satuan['polda']->nama.' ('.$satuan['polres']->nama.'). Akun uji yang sudah ada dipindah ke sana dan diaktifkan lagi dengan kata sandi baru.');

        if (! $this->confirm('Lanjutkan?')) {
            $this->info('Dibatalkan. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        $tetap = [];

        if ($this->option('sandi-tetap') && ! $nonaktifkan) {
            $penguji = $this->mintaSandi('9 akun penguji');
            $admin = $penguji === null ? null : $this->mintaSandi('Super Admin');

            if ($admin === null) {
                return self::FAILURE;
            }

            // Penguji yang memegang sandi bersama tidak boleh bisa masuk sebagai Super Admin.
            if ($admin === $penguji) {
                $this->error('Kata sandi Super Admin harus berbeda dari sandi penguji. Tidak ada yang diubah.');

                return self::FAILURE;
            }

            $tetap = ['R1' => $admin, 'penguji' => $penguji];
        }

        $baris = DB::transaction(function () use ($audit, $nonaktifkan, $satuan, $tetap) {
            if ($nonaktifkan) {
                // Dicari lewat pola, supaya akun uji dengan penamaan lama ikut nonaktif.
                return Pengguna::where('email', 'like', 'uji-%@senlert.test')->get()
                    ->map(function (Pengguna $pengguna) use ($audit) {
                        $pengguna->update(['aktif' => false]);
                        $this->akhiriAkses($audit, $pengguna, 'akun.uji_nonaktifkan');

                        return [$pengguna->email, 'nonaktif'];
                    })->all();
            }

            $baris = [];

            foreach (self::CAKUPAN as $kode => $tingkat) {
                $peran = PeranKode::from($kode);
                $email = 'uji-'.Str::kebab($peran->name).'@senlert.test';
                // Tanpa simbol, supaya tidak rusak oleh pemformat konsol dan mudah disalin.
                $sandi = $tetap[$kode] ?? $tetap['penguji'] ?? Str::password(16, symbols: false);

                $pengguna = Pengguna::updateOrCreate(['email' => $email], [
                    'nama' => 'UJI '.$peran->label(),
                    'satuan_id' => $satuan[$tingkat]->id,
                    'password' => $sandi,
                    'aktif' => true,
                    'harus_ganti_sandi' => ! $tetap,
                    'gagal_login' => 0,
                    'terkunci_sampai' => null,
                ]);

                $penugasan = PenugasanPeran::firstOrCreate([
                    'pengguna_id' => $pengguna->id,
                    'peran_id' => Peran::where('kode', $kode)->firstOrFail()->id,
                    'cakupan_satuan_id' => $satuan[$tingkat]->id,
                ]);
                // Pindah Polda: penugasan di Polda sebelumnya tidak boleh tersisa, supaya cakupannya tidak rangkap.
                PenugasanPeran::where('pengguna_id', $pengguna->id)->whereKeyNot($penugasan->id)->delete();

                $this->akhiriAkses($audit, $pengguna, 'akun.uji_buat');
                $baris[] = [$email, $peran->label(), $satuan[$tingkat]->kode, $tetap ? '(yang Anda ketik)' : $sandi];
            }

            return $baris;
        });

        if ($nonaktifkan) {
            $this->table(['Email', 'Status'], $baris);

            return self::SUCCESS;
        }

        $this->table(['Email', 'Peran', 'Cakupan', 'Kata sandi'], $baris);
        $this->warn($tetap
            ? 'Bagikan hanya sandi penguji lewat jalur aman. Sandi Super Admin untuk Anda sendiri.'
            : 'Kata sandi hanya ditampilkan sekali dan wajib diganti saat masuk pertama.');
        $this->warn('Selesai menguji, jalankan lagi dengan --nonaktifkan.');

        return self::SUCCESS;
    }

    // Diketik saat dijalankan, supaya orang yang membaca repo tidak bisa masuk ke produksi.
    private function mintaSandi(string $untuk): ?string
    {
        $sandi = (string) $this->secret("Kata sandi tetap untuk {$untuk}");

        $galat = match (true) {
            mb_strlen($sandi) < 10 => 'Kata sandi minimal 10 karakter.',
            $sandi === AkunLokalSeeder::SANDI => 'Sandi lokal tertulis di repo, jangan dipakai di sini.',
            $sandi !== $this->secret("Ulangi kata sandi {$untuk}") => 'Ulangan kata sandi tidak sama.',
            default => null,
        };

        if ($galat !== null) {
            $this->error($galat.' Tidak ada yang diubah.');

            return null;
        }

        return $sandi;
    }

    // Sesi dan token lama tidak boleh tetap berlaku; setiap perubahan akun dicatat.
    private function akhiriAkses(AuditLogger $audit, Pengguna $pengguna, string $aksi): void
    {
        $pengguna->tokens()->delete();
        DB::table(config('session.table'))->where('user_id', $pengguna->id)->delete();
        $audit->catat(null, $aksi, 'pengguna', $pengguna->id, null, ['email' => $pengguna->email]);
    }
}
