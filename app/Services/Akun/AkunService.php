<?php

namespace App\Services\Akun;

use App\Enums\PeranKode;
use App\Models\KodeVerifikasi;
use App\Models\PenugasanPeran;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\Satuan;
use App\Services\Audit\AuditLogger;
use App\Services\Otp\OtpException;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use DomainException;

/**
 * Pengelolaan akun oleh Super Admin (PRD bagian 4 R1 dan 13.2).
 */
class AkunService
{
    public const BATAS_GAGAL_LOGIN = 5;

    public const LAMA_KUNCI_MENIT = 15;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{nama: string, email: string, nrp?: ?string, satuan_id: int, peran: list<array{kode: string, cakupan_satuan_id: int}>}  $data
     * @return array{pengguna: Pengguna, kata_sandi_awal: string}
     */
    public function buat(Pengguna $admin, array $data, ?string $kataSandiAwal = null): array
    {
        $this->pastikanSuperAdmin($admin);

        $kataSandi = $kataSandiAwal ?? $this->kataSandiSementara();

        // Dua kiriman serentak sama-sama lolos validasi unique; yang kalah ditolak indeks unik DB dan dijawab seperti galat validasi, bukan 500.
        try {
            return $this->simpanAkunBaru($admin, $data, $kataSandi);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Username atau NRP ini sudah dipakai akun lain.']);
        }
    }

    /** @return array{pengguna: Pengguna, kata_sandi_awal: string} */
    private function simpanAkunBaru(Pengguna $admin, array $data, string $kataSandi): array
    {
        return DB::transaction(function () use ($admin, $data, $kataSandi) {
            $pengguna = Pengguna::create([
                'nama' => $data['nama'],
                'email' => $data['email'],
                'nrp' => $data['nrp'] ?? null,
                'pangkat' => $data['pangkat'] ?? null,
                'satuan_id' => $data['satuan_id'],
                'password' => Hash::make($kataSandi),
                'aktif' => true,
                'harus_ganti_sandi' => true,
            ]);

            foreach ($data['peran'] as $peran) {
                $this->tambahPeran($admin, $pengguna, $peran['kode'], $peran['cakupan_satuan_id']);
            }

            $this->audit->catat($admin, 'akun.buat', 'pengguna', $pengguna->id, null, ['email' => $pengguna->email]);

            return ['pengguna' => $pengguna->refresh(), 'kata_sandi_awal' => $kataSandi];
        });
    }

    public function setAktif(Pengguna $admin, Pengguna $target, bool $aktif): Pengguna
    {
        $this->pastikanSuperAdmin($admin);

        if (! $aktif && $admin->is($target)) {
            throw new DomainException('Anda tidak dapat menonaktifkan akun sendiri.');
        }

        if (! $aktif && $target->aktif && ! $this->adaSuperAdminLain($target->id)) {
            throw new DomainException('Ini akun Super Admin (akses penuh) aktif terakhir. Tambahkan akun Super Admin lain sebelum menonaktifkannya.');
        }

        return DB::transaction(function () use ($admin, $target, $aktif) {
            $sebelum = ['aktif' => $target->aktif];
            $target->update(['aktif' => $aktif]);

            if (! $aktif) {
                $target->tokens()->delete();
            }

            $this->audit->catat($admin, $aktif ? 'akun.aktifkan' : 'akun.nonaktifkan', 'pengguna', $target->id, $sebelum, ['aktif' => $aktif]);

            return $target->refresh();
        });
    }

    /**
     * Hapus akun permanen (Super Admin). Hanya akun tanpa riwayat kerja: akun yang pernah membuat tiket,
     * bukti, atau catatan lain ditolak database (FK restrict), dan harus dinonaktifkan saja agar jejak utuh.
     */
    public function hapus(Pengguna $admin, Pengguna $target): void
    {
        $this->pastikanSuperAdmin($admin);

        if ($admin->is($target)) {
            throw new DomainException('Anda tidak dapat menghapus akun sendiri.');
        }

        if ($target->aktif && ! $this->adaSuperAdminLain($target->id)) {
            throw new DomainException('Ini akun Super Admin (akses penuh) aktif terakhir. Tambahkan akun Super Admin lain sebelum menghapusnya.');
        }

        $sebelum = ['email' => $target->email, 'nama' => $target->nama, 'satuan_id' => $target->satuan_id];

        try {
            DB::transaction(function () use ($admin, $target, $sebelum) {
                $target->tokens()->delete();
                $target->penugasanPeran()->delete();
                $target->delete();
                $this->audit->catat($admin, 'akun.hapus', 'pengguna', $target->id, $sebelum, null);
            });
        } catch (\Illuminate\Database\QueryException) {
            throw new DomainException('Akun ini punya riwayat kerja (tiket, bukti, atau catatan) sehingga tidak bisa dihapus. Nonaktifkan saja.');
        }
    }

    public function tambahPeran(Pengguna $admin, Pengguna $pengguna, string $kode, int $cakupanSatuanId, ?\DateTimeInterface $berlakuSampai = null, bool $ubahMasaBerlaku = true): PenugasanPeran
    {
        $this->pastikanSuperAdmin($admin);

        $peran = Peran::where('kode', $kode)->firstOrFail();

        // Super Admin dan Command Center melihat data nasional: hanya boleh ditugaskan di Mabes.
        if (in_array($peran->dasar, [PeranKode::SuperAdmin, PeranKode::CommandCenter], true)
            && Satuan::whereKey($cakupanSatuanId)->value('jenis') !== 'mabes') {
            throw new DomainException("Peran {$peran->nama} hanya boleh ditugaskan di satuan tingkat Mabes.");
        }

        return DB::transaction(function () use ($admin, $pengguna, $peran, $cakupanSatuanId, $berlakuSampai, $ubahMasaBerlaku) {
            $penugasan = PenugasanPeran::firstOrNew(
                ['pengguna_id' => $pengguna->id, 'peran_id' => $peran->id, 'cakupan_satuan_id' => $cakupanSatuanId],
            );
            if ($ubahMasaBerlaku) {
                $penugasan->berlaku_sampai = $berlakuSampai;
            }

            if (! $penugasan->exists || $penugasan->isDirty()) {
                $penugasan->save();
                $this->audit->catat($admin, 'akun.tambah_peran', 'pengguna', $pengguna->id, null, [
                    'peran' => $peran->kode,
                    'cakupan_satuan_id' => $cakupanSatuanId,
                    'berlaku_sampai' => $penugasan->berlaku_sampai?->toIso8601String(),
                ]);
            }

            return $penugasan;
        });
    }

    public function hapusPeran(Pengguna $admin, PenugasanPeran $penugasan): void
    {
        $this->pastikanSuperAdmin($admin);

        if ($penugasan->pengguna_id === $admin->id && $penugasan->peran->dasar === PeranKode::SuperAdmin) {
            throw new DomainException('Anda tidak dapat menghapus peran Super Admin milik sendiri.');
        }

        if ($penugasan->peran->dasar === PeranKode::SuperAdmin && ! $this->adaSuperAdminLain($penugasan->pengguna_id, $penugasan->id)) {
            throw new DomainException('Ini peran Super Admin aktif terakhir. Tambahkan akun Super Admin lain sebelum menghapusnya.');
        }

        $sebelum = $penugasan->only(['pengguna_id', 'peran_id', 'cakupan_satuan_id']);
        $penugasan->delete();

        $this->audit->catat($admin, 'akun.hapus_peran', 'pengguna', $sebelum['pengguna_id'], $sebelum, null);
    }

    public function ubahIdentitas(Pengguna $admin, Pengguna $target, array $data): void
    {
        $this->pastikanSuperAdmin($admin);

        DB::transaction(function () use ($admin, $target, $data) {
            $sebelum = $target->only(['nama', 'pangkat', 'email']);
            $target->fill($data);
            if (! $target->isDirty(['nama', 'pangkat', 'email'])) {
                return;
            }
            if ($target->isDirty('email')) {
                KodeVerifikasi::where('pengguna_id', $target->id)->whereNull('dipakai_pada')->delete();
            }
            $target->save();
            $this->audit->catat($admin, 'akun.ubah_identitas', 'pengguna', $target->id, $sebelum, $target->only(['nama', 'pangkat', 'email']));
        });
    }

    /**
     * Super Admin membuat kata sandi sementara untuk akun lain. Semua token dan sesi akun itu dicabut,
     * kunci gagal masuk dibuka, dan pemilik wajib mengganti kata sandi saat masuk.
     */
    public function resetKataSandi(Pengguna $admin, Pengguna $target, ?string $kataSandi = null, bool $wajibGanti = true): string
    {
        $this->pastikanSuperAdmin($admin);

        if ($admin->is($target)) {
            throw new DomainException('Untuk akun sendiri, gunakan menu Ganti kata sandi.');
        }

        $kataSandi ??= $this->kataSandiSementara();

        DB::transaction(function () use ($admin, $target, $kataSandi, $wajibGanti) {
            $target->update([
                'password' => $kataSandi,
                'harus_ganti_sandi' => $wajibGanti,
                'gagal_login' => 0,
                'terkunci_sampai' => null,
            ]);
            $target->tokens()->delete();
            $this->cabutSesiWeb($target);
            KodeVerifikasi::where('pengguna_id', $target->id)->whereNull('dipakai_pada')->delete();

            $this->audit->catat($admin, 'akun.reset_sandi', 'pengguna', $target->id);
        });

        return $kataSandi;
    }

    /**
     * Ganti kata sandi oleh pengguna sendiri. Kata sandi baru minimal 10 karakter (PRD 16 bagian pengembangan).
     */
    public function gantiKataSandi(Pengguna $pengguna, string $lama, string $baru): Pengguna
    {
        // Akun uji bersandi tetap dipakai bersama; satu penguji tidak boleh mengunci yang lain.
        if (! $pengguna->harus_ganti_sandi && Str::is('uji-*@senlert.test', $pengguna->email)) {
            throw new DomainException('Kata sandi akun uji tidak bisa diganti di sini. Hanya pengelola yang bisa mengubahnya.');
        }

        if (! Hash::check($lama, $pengguna->password)) {
            throw new DomainException('Kata sandi lama salah.');
        }

        if (Hash::check($baru, $pengguna->password)) {
            throw new DomainException('Kata sandi baru tidak boleh sama dengan yang lama.');
        }

        $pengguna->update([
            'password' => $baru,
            'harus_ganti_sandi' => false,
            'sandi_diganti_pada' => now(),
        ]);

        // Token di perangkat lain dicabut; token yang dipakai untuk permintaan ini tetap berlaku.
        $dipakai = $pengguna->currentAccessToken();
        $pengguna->tokens()
            ->when($dipakai instanceof PersonalAccessToken, fn ($q) => $q->whereKeyNot($dipakai->getKey()))
            ->delete();
        $this->cabutSesiWeb($pengguna, request()->hasSession() ? request()->session()->getId() : null);

        $this->audit->catat($pengguna, 'akun.ganti_sandi', 'pengguna', $pengguna->id);

        return $pengguna->refresh();
    }

    /**
     * Verifikasi email dan kata sandi. Akun terkunci dan percobaan gagal dicatat di sini.
     *
     * @throws AkunTerkunciException
     * @throws ValidationException
     */
    public function masuk(string $login, string $kataSandi): Pengguna
    {
        $login = trim($login);
        $pengguna = str_contains($login, '@')
            ? Pengguna::where('email', $login)->first()
            : Pengguna::where('nrp', $login)->first();

        if ($pengguna && $pengguna->terkunci_sampai && $pengguna->terkunci_sampai->isFuture()) {
            throw new AkunTerkunciException($pengguna->terkunci_sampai);
        }

        if (! $pengguna || ! $pengguna->aktif || ! Hash::check($kataSandi, $pengguna->password)) {
            if ($pengguna && $pengguna->aktif) {
                $this->catatGagal($pengguna);
            }

            throw ValidationException::withMessages(['login' => 'Username atau kata sandi salah.']);
        }

        if ($pengguna->gagal_login !== 0 || $pengguna->terkunci_sampai !== null) {
            $pengguna->update(['gagal_login' => 0, 'terkunci_sampai' => null]);
        }

        return $pengguna;
    }

    /**
     * Verifikasi kode OTP setelah kata sandi benar. Kode salah menambah hitungan percobaan; di batas
     * maksimum tantangan mati. Kode benar hanya berlaku sekali.
     *
     * @throws OtpException
     */
    public function verifikasiOtp(string $tantangan, string $kode): Pengguna
    {
        [$pengguna, $galat] = DB::transaction(function () use ($tantangan, $kode) {
            $otp = KodeVerifikasi::with('pengguna')->where('tantangan', $tantangan)->lockForUpdate()->first();
            $batas = config('otp.batas_salah');

            if (! $otp || ! $otp->pengguna?->aktif) {
                return [null, 'Kode verifikasi tidak dikenali. Masuk ulang.'];
            }

            if ($otp->dipakai_pada) {
                return [null, 'Kode verifikasi sudah dipakai. Masuk ulang.'];
            }

            if ($otp->percobaan >= $batas) {
                return [null, 'Kode verifikasi sudah tidak berlaku. Masuk ulang.'];
            }

            if ($otp->kadaluarsa_pada->isPast()) {
                return [null, 'Kode verifikasi sudah tidak berlaku. Masuk ulang untuk menerima kode baru.'];
            }

            if (! Hash::check($kode, $otp->kode_hash)) {
                // Disimpan di dalam transaksi yang tidak dibatalkan, sehingga hitungan tetap naik.
                $otp->update(['percobaan' => $otp->percobaan + 1]);
                $sisa = max(0, $batas - $otp->percobaan);

                return [null, $sisa > 0
                    ? "Kode verifikasi salah. Sisa percobaan: {$sisa}."
                    : 'Kode verifikasi salah dan sudah tidak berlaku. Masuk ulang.'];
            }

            $otp->update(['dipakai_pada' => now()]);

            return [$otp->pengguna, null];
        });

        if ($galat !== null) {
            throw new OtpException($galat);
        }

        return $pengguna;
    }

    /**
     * Masih ada Super Admin lain yang bisa masuk: akun aktif dengan penugasan Super Admin yang berlaku,
     * selain akun $kecualiPengguna (atau selain satu penugasan saja bila $kecualiPenugasan diisi).
     */
    private function adaSuperAdminLain(int $kecualiPengguna, ?int $kecualiPenugasan = null): bool
    {
        return PenugasanPeran::query()
            ->whereHas('peran', fn ($q) => $q->where('dasar', PeranKode::SuperAdmin->value))
            ->whereHas('pengguna', fn ($q) => $q->where('aktif', true))
            ->where(fn ($q) => $q->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>', now()))
            ->when($kecualiPenugasan, fn ($q) => $q->whereKeyNot($kecualiPenugasan), fn ($q) => $q->where('pengguna_id', '!=', $kecualiPengguna))
            ->exists();
    }

    /** Mudah didiktekan: tanpa simbol dan tanpa karakter mirip (0/O/o, 1/l/I). */
    private function kataSandiSementara(int $panjang = 16): string
    {
        $huruf = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';

        return implode('', array_map(fn () => $huruf[random_int(0, strlen($huruf) - 1)], range(1, $panjang)));
    }

    // shortcut: hanya driver sesi "database" (bawaan proyek); driver lain butuh pencabutan sendiri bila dipakai.
    private function cabutSesiWeb(Pengguna $pengguna, ?string $kecuali = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::table(config('session.table'))
            ->where('user_id', $pengguna->id)
            ->when($kecuali, fn ($q) => $q->where('id', '!=', $kecuali))
            ->delete();
    }

    private function catatGagal(Pengguna $pengguna): void
    {
        $gagal = $pengguna->gagal_login + 1;

        if ($gagal >= self::BATAS_GAGAL_LOGIN) {
            $pengguna->update(['gagal_login' => 0, 'terkunci_sampai' => now()->addMinutes(self::LAMA_KUNCI_MENIT)]);

            return;
        }

        $pengguna->update(['gagal_login' => $gagal]);
    }

    private function pastikanSuperAdmin(Pengguna $admin): void
    {
        if (! $admin->punyaPeran(PeranKode::SuperAdmin)) {
            throw new AuthorizationException('Hanya Super Admin yang dapat mengelola akun.');
        }
    }
}
