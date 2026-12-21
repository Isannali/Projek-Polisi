<?php

namespace App\Console\Commands;

use App\Models\Pengguna;
use App\Models\PenugasanPeran;
use App\Models\Peran;
use App\Models\Satuan;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Satu akun per Polda (2 Desember 2026): username = singkatan Polda di domain instalasi ini,
 * peran Polda bercakupan Polda itu. Kata sandi awal acak dan tidak ditampilkan; Super Admin membagikannya lewat
 * Atur ulang kata sandi di Pengguna & hak (tampil sekali), dan pemilik wajib menggantinya saat masuk. Aman diulang:
 * akun yang sudah ada dilewati. Di produksi dijalankan lewat workflow akun-polda-produksi.yml.
 */
class AkunPoldaCommand extends Command
{
    protected $signature = 'ews:akun-polda {--domain=polisi.test : Domain username} {--jalankan : Simpan; tanpa opsi ini hanya menampilkan daftar}';

    protected $description = 'Buat satu akun untuk setiap Polda dengan username singkatan Polda.';

    public static function username(Satuan $polda, string $domain): string
    {
        return Str::lower(str_replace(['-', ' ', '_'], '', (string) $polda->kode)).'@'.$domain;
    }

    public function handle(AuditLogger $audit): int
    {
        $peran = Peran::where('nama', PeranPoldaCommand::NAMA)->get()->first(fn (Peran $p) => ! $p->bawaan());
        if (! $peran) {
            $this->error('Peran Polda belum ada. Jalankan ews:peran-polda --jalankan dulu.');

            return self::FAILURE;
        }

        $domain = Str::lower(trim((string) $this->option('domain')));
        $polda = Satuan::query()->where('jenis', 'polda')->where('aktif', true)->orderBy('nama')->get(['id', 'nama', 'kode']);
        $ada = Pengguna::whereIn('email', $polda->map(fn (Satuan $s) => self::username($s, $domain)))->pluck('email')->flip();
        $baru = $polda->reject(fn (Satuan $s) => isset($ada[self::username($s, $domain)]));

        $this->table(['Polda', 'Username', 'Status'], $polda->map(fn (Satuan $s) => [
            $s->nama, self::username($s, $domain), isset($ada[self::username($s, $domain)]) ? 'sudah ada' : 'akan dibuat',
        ]));

        if ($baru->isEmpty()) {
            $this->info('Semua akun Polda sudah ada.');

            return self::SUCCESS;
        }
        if (! $this->option('jalankan')) {
            $this->info('Belum ada yang dibuat. Jalankan dengan --jalankan untuk menyimpan.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($baru, $domain, $peran, $audit) {
            foreach ($baru as $s) {
                $akun = Pengguna::create([
                    'nama' => $s->nama, 'email' => self::username($s, $domain), 'satuan_id' => $s->id,
                    // Tidak diketahui siapa pun: dibagikan lewat Atur ulang kata sandi.
                    'password' => Hash::make(Str::password(32)),
                    'aktif' => true, 'harus_ganti_sandi' => true,
                ]);
                PenugasanPeran::create(['pengguna_id' => $akun->id, 'peran_id' => $peran->id, 'cakupan_satuan_id' => $s->id]);
                $audit->catat(null, 'akun.buat', 'pengguna', $akun->id, null, ['email' => $akun->email, 'peran' => $peran->kode, 'cakupan_satuan_id' => $s->id]);
            }
        });

        $this->info('Selesai: '.$baru->count().' akun Polda dibuat. Bagikan akses lewat Atur ulang kata sandi di Pengguna & hak.');

        return self::SUCCESS;
    }
}
