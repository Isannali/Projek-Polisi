<?php

namespace App\Console\Commands;

use App\Enums\PeranKode;
use App\Models\PenugasanPeran;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\Satuan;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Satu akun Mabes (peran Mabes, bukan Super Admin). Sandi awal acak dan tidak ditampilkan; Super Admin
 * membagikannya lewat Atur ulang kata sandi di Pengguna & hak, dan pemilik wajib menggantinya saat masuk.
 * Email yang sudah terpakai ditolak, supaya akun yang ada tidak tertimpa. Di produksi lewat akun-mabes-produksi.yml.
 *
 * Dengan --peran (misalnya Kapolri) akun memakai peran tambahan berdasar Mabes dengan nama itu. Peran dibuat bila belum
 * ada, dengan hak yang sama dengan peran Mabes saat itu; sesudahnya punya kolom sendiri di matriks Hak akses.
 */
class AkunMabesCommand extends Command
{
    protected $signature = 'ews:akun-mabes {email : Email akun Mabes} {--nama=Mabes : Nama akun} {--peran= : Nama peran tambahan setara Mabes, misalnya Kapolri} {--hanya-lihat : Peran baru hanya bisa melihat, tanpa aksi} {--jalankan : Simpan; tanpa opsi ini hanya memeriksa}';

    protected $description = 'Buat satu akun Mabes (bukan Super Admin).';

    public function handle(AuditLogger $audit): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $mabes = Satuan::where('kode', 'MABES')->first();
        $dasar = Peran::where('kode', PeranKode::CommandCenter->value)->first();
        $namaPeran = trim((string) $this->option('peran'));
        $peran = $namaPeran === '' ? $dasar
            : Peran::where('nama', $namaPeran)->get()->first(fn (Peran $p) => ! $p->bawaan() && $p->dasar === PeranKode::CommandCenter);

        $galat = match (true) {
            ! filter_var($email, FILTER_VALIDATE_EMAIL) => 'Email tidak valid.',
            ! $mabes || ! $dasar => 'Satuan MABES atau peran Mabes belum ada. Jalankan DatabaseSeeder dulu.',
            Pengguna::where('email', $email)->exists() => 'Email sudah terpakai. Tidak ada yang diubah.',
            default => null,
        };

        if ($galat !== null) {
            $this->error($galat);

            return self::FAILURE;
        }

        $db = DB::connection();
        $this->warn('Database tujuan: '.$db->getDriverName().' '.$db->getConfig('host').' / '.$db->getDatabaseName());
        $this->table(['Email', 'Nama', 'Peran', 'Cakupan'], [[$email, $this->option('nama'), $peran?->nama ?? $namaPeran.' (peran baru, hak sama dengan Mabes)', $mabes->nama]]);

        if (! $this->option('jalankan')) {
            $this->info('Belum ada yang dibuat. Jalankan dengan --jalankan untuk menyimpan.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($audit, $email, $mabes, $peran, $dasar, $namaPeran) {
            if (! $peran) {
                // Penomoran sama dengan HakAksesService::tambahPeran: kode C berikutnya.
                $nomor = Peran::where('kode', 'like', 'C%')->lockForUpdate()->pluck('kode')->map(fn (string $k) => (int) substr($k, 1))->max() + 1;
                $peran = Peran::create(['kode' => 'C'.$nomor, 'nama' => $namaPeran, 'dasar' => PeranKode::CommandCenter, 'hak' => $dasar->hak, 'hanya_lihat' => (bool) $this->option('hanya-lihat')]);
                $audit->catat(null, 'hak.tambah_peran', 'peran', $peran->id, null, ['nama' => $namaPeran, 'dasar' => PeranKode::CommandCenter->value]);
            }
            $akun = Pengguna::create([
                'nama' => $this->option('nama'), 'email' => $email, 'satuan_id' => $mabes->id,
                // Tidak diketahui siapa pun: dibagikan lewat Atur ulang kata sandi.
                'password' => Str::password(32), 'aktif' => true, 'harus_ganti_sandi' => true,
            ]);
            PenugasanPeran::create(['pengguna_id' => $akun->id, 'peran_id' => $peran->id, 'cakupan_satuan_id' => $mabes->id]);
            $audit->catat(null, 'akun.buat', 'pengguna', $akun->id, null, ['email' => $email, 'peran' => $peran->kode]);
        });

        $this->info('Akun '.($namaPeran ?: 'Mabes').' dibuat. Bagikan akses lewat Atur ulang kata sandi di Pengguna & hak.');

        return self::SUCCESS;
    }
}
