<?php

namespace App\Services\Akses;

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Services\Audit\AuditLogger;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Pengaturan hak akses oleh Super Admin: per peran, peran tambahan, dan pengecualian per akun. */
class HakAksesService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Simpan hak seluruh peran selain Super Admin.
     *
     * @param  array<int|string, list<string>>  $pilihan  id peran => daftar hak yang dicentang
     */
    public function simpanPeran(Pengguna $admin, array $pilihan): void
    {
        $this->pastikanSuperAdmin($admin);

        DB::transaction(function () use ($admin, $pilihan) {
            foreach (Peran::whereIn('id', array_keys($pilihan))->get() as $peran) {
                if ($peran->dasar === PeranKode::SuperAdmin) {
                    continue;
                }

                $lama = $this->saring($peran->daftarHak());
                // Hak Scrap Now diatur per akun (tak ada centang di matriks): nilai peran dipertahankan, karena pemantau notifikasi masih memakainya.
                $manual = Hak::PengambilanManual->value;
                $baru = $this->saring([...array_diff($pilihan[$peran->id], [$manual]), ...(in_array($manual, $lama, true) ? [$manual] : [])]);

                if ($baru === $lama) {
                    continue;
                }

                $bawaan = $this->saring(array_column(Hak::bawaan($peran->dasar), 'value'));
                $peran->update(['hak' => $baru === $bawaan ? null : $baru]);
                $this->audit->catat($admin, 'hak.peran', 'peran', $peran->id, ['hak' => $lama], ['hak' => $baru]);
            }
        });
    }

    public function kembalikanPeran(Pengguna $admin, ?Peran $peran = null): void
    {
        $this->pastikanSuperAdmin($admin);

        DB::transaction(function () use ($admin, $peran) {
            foreach ($peran ? [$peran] : Peran::whereNotNull('hak')->get() as $item) {
                $sebelum = ['hak' => $item->daftarHak()];
                $item->update(['hak' => null]);
                $this->audit->catat($admin, 'hak.peran_bawaan', 'peran', $item->id, $sebelum, null);
            }
        });
    }

    public function tambahPeran(Pengguna $admin, string $nama, PeranKode $dasar): Peran
    {
        $this->pastikanSuperAdmin($admin);

        if ($dasar === PeranKode::SuperAdmin) {
            throw new DomainException('Peran tambahan tidak boleh berdasar Super Admin.');
        }

        return DB::transaction(function () use ($admin, $nama, $dasar) {
            $nomor = Peran::where('kode', 'like', 'C%')->lockForUpdate()->pluck('kode')
                ->map(fn (string $kode) => (int) substr($kode, 1))->max() + 1;

            if ($nomor > 999) {
                throw new DomainException('Jumlah peran tambahan sudah mencapai batas.');
            }

            $peran = Peran::create(['kode' => 'C'.$nomor, 'nama' => $nama, 'dasar' => $dasar]);
            $this->audit->catat($admin, 'hak.tambah_peran', 'peran', $peran->id, null, ['nama' => $nama, 'dasar' => $dasar->value]);

            return $peran;
        });
    }

    public function hapusPeran(Pengguna $admin, Peran $peran): void
    {
        $this->pastikanSuperAdmin($admin);

        if ($peran->bawaan() || $peran->kode === Peran::KODE_OWNER) {
            throw new DomainException('Peran bawaan R1 sampai R10 dan Owner tidak dapat dihapus.');
        }

        if (DB::table('pengguna_peran')->where('peran_id', $peran->id)->exists()) {
            throw new DomainException('Peran masih dipakai akun. Hapus penugasannya dulu di menu Akun.');
        }

        $sebelum = $peran->only(['kode', 'nama']);
        $peran->delete();
        $this->audit->catat($admin, 'hak.hapus_peran', 'peran', $peran->id, $sebelum, null);
    }

    /**
     * Pengecualian satu akun. Nilai "izinkan" atau "tolak" disimpan; nilai lain berarti ikut peran.
     *
     * @param  array<string, ?string>  $pilihan  hak => ikut|izinkan|tolak
     */
    public function simpanAkun(Pengguna $admin, Pengguna $target, array $pilihan): void
    {
        $this->pastikanSuperAdmin($admin);

        if ($target->semuaPeranan()->contains(fn ($item) => $item->peran === PeranKode::SuperAdmin)) {
            throw new DomainException('Super Admin selalu punya semua hak, jadi tidak perlu pengecualian.');
        }

        DB::transaction(function () use ($admin, $target, $pilihan) {
            $sebelum = $target->hakKhusus();
            DB::table('pengguna_hak')->where('pengguna_id', $target->id)->delete();

            foreach (Hak::cases() as $hak) {
                $nilai = $pilihan[$hak->value] ?? null;

                if ($nilai === 'izinkan' || $nilai === 'tolak') {
                    DB::table('pengguna_hak')->insert(['pengguna_id' => $target->id, 'hak' => $hak->value, 'diizinkan' => $nilai === 'izinkan']);
                }
            }
            Pengguna::lupakanPeran();

            $sesudah = $target->hakKhusus();

            if ($sebelum !== $sesudah) {
                $this->audit->catat($admin, 'hak.akun', 'pengguna', $target->id, $sebelum, $sesudah);
            }
        });
    }

    /**
     * @param  list<string>  $hak
     * @return list<string> hak yang dikenal, urut seperti enum
     */
    private function saring(array $hak): array
    {
        return array_values(array_intersect(array_column(Hak::cases(), 'value'), $hak));
    }

    private function pastikanSuperAdmin(Pengguna $admin): void
    {
        if (! $admin->punyaPeran(PeranKode::SuperAdmin)) {
            throw new AuthorizationException('Hanya Super Admin yang dapat mengatur hak akses.');
        }
    }
}
