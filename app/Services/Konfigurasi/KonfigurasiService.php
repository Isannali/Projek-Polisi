<?php

namespace App\Services\Konfigurasi;

use App\Services\Ews\LevelOtomatis;
use App\Services\Ews\SkorEws;
use App\Enums\Hak;
use App\Models\AmbangLevel;
use App\Models\KamusSlang;
use App\Models\KataKunci;
use App\Models\Pengaturan;
use App\Services\Ingesti\RekomendasiKataKunci;
use App\Models\Pengguna;
use App\Support\Kategori;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use DomainException;

/**
 * Pengaturan kata kunci, kategori, kamus slang, dan ambang level oleh Super Admin (PRD bagian 4 R1 dan 7).
 * Bobot skor tidak lagi di sini: rumusnya tetap di config/ews.php dan ambangnya di menu Parameter.
 */
class KonfigurasiService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<array{kelompok: string, kata: string, aktif: bool, topik?: string}>  $perubahan
     */
    public function ubahKataKunci(Pengguna $admin, array $perubahan): int
    {
        $this->pastikanSuperAdmin($admin);

        // Tidak dibatasi sekali sebulan (seperti kamus slang): berlaku mulai siklus pengambilan berikutnya.
        return DB::transaction(function () use ($admin, $perubahan) {
            // Yang dinonaktifkan diproses lebih dulu agar tukar kata dalam satu simpanan lolos batas.
            $urut = collect($perubahan)->sortBy(fn ($b) => $b['aktif'] ? 1 : 0)->values();
            foreach ($urut as $baris) {
                $kata = KataKunci::firstOrNew(['kelompok' => $baris['kelompok'], 'kata' => $baris['kata']]);
                $kata->topik = $baris['topik'] ?? $kata->topik ?? 'umum';
                $kata->aktif = $baris['aktif'];
                $kata->versi = ($kata->exists ? $kata->versi + 1 : 1);
                $kata->diubah_oleh = $admin->id;
                $kata->diubah_pada = now();
                $kata->save();
            }

            $this->catat($admin, 'konfigurasi.kata_kunci', ['jumlah' => count($perubahan)]);

            return count($perubahan);
        });
    }

    /** Usulan kata kunci yang ditolak admin; tidak diusulkan lagi. Menyimpan 500 terakhir. */
    public function abaikanRekomendasi(Pengguna $admin, string $kata): void
    {
        $this->pastikanSuperAdmin($admin);

        DB::transaction(function () use ($admin, $kata) {
            $daftar = (array) (Pengaturan::find(RekomendasiKataKunci::KUNCI_ABAIKAN)?->nilai ?? []);
            $daftar = array_slice(array_values(array_unique([...$daftar, $kata])), -500);
            Pengaturan::updateOrCreate(['kunci' => RekomendasiKataKunci::KUNCI_ABAIKAN], ['nilai' => $daftar, 'diubah_oleh' => $admin->id]);
            $this->catat($admin, 'konfigurasi.rekomendasi_abaikan', ['kata' => $kata]);
        });
    }

    /**
     * Label dan jenis kategori. Disimpan sebagai timpaan di pengaturan 'kategori'; config tetap bawaan.
     *
     * @param  array<string, array{label: string, jenis: string}>  $kategori  kode => label dan jenis ('internal'|'eksternal'|'')
     */
    public function ubahKategori(Pengguna $admin, array $kategori): int
    {
        $this->pastikanSuperAdmin($admin);

        $dikenal = KataKunci::query()->distinct()->pluck('topik')->merge(array_keys(config('kategori.topik', [])))->all();
        foreach ($kategori as $kode => $baris) {
            $label = trim($baris['label'] ?? '');
            if (! in_array($kode, $dikenal, true) || $label === '' || mb_strlen($label) > 60 || ! in_array($baris['jenis'] ?? '', ['internal', 'eksternal', ''], true)) {
                throw new DomainException("Kategori {$kode} belum benar. Kode harus diisi, label 1 sampai 60 huruf, jenis internal atau eksternal.");
            }
            $kategori[$kode] = ['label' => $label, 'jenis' => $baris['jenis'] ?? ''];
        }

        DB::transaction(function () use ($admin, $kategori) {
            Pengaturan::updateOrCreate(['kunci' => Kategori::KUNCI], ['nilai' => $kategori, 'diubah_oleh' => $admin->id]);
            $this->catat($admin, 'konfigurasi.kategori', ['jumlah' => count($kategori)]);
        });
        Kategori::lupakan();

        return count($kategori);
    }

    /**
     * Kamus slang dan plesetan. Tidak dibatasi sekali sebulan: ini daftar kata, bukan parameter skor,
     * dan perlu diperbarui cepat saat istilah baru muncul.
     *
     * @param  list<array{bentuk: string, baku: string, aktif: bool}>  $entri
     */
    public function ubahKamusSlang(Pengguna $admin, array $entri): int
    {
        $this->pastikanSuperAdmin($admin);

        return DB::transaction(function () use ($admin, $entri) {
            foreach ($entri as $baris) {
                KamusSlang::updateOrCreate(
                    ['bentuk' => mb_strtolower(trim($baris['bentuk']))],
                    ['baku' => mb_strtolower(trim($baris['baku'])), 'aktif' => $baris['aktif'], 'diubah_oleh' => $admin->id],
                );
            }

            $this->catat($admin, 'konfigurasi.kamus_slang', ['jumlah' => count($entri)]);

            return count($entri);
        });
    }

    /**
     * @param  array<string, int>  $batasBawah  batas bawah interaksi per level (rendah, sedang, tinggi, kritis)
     */
    public function ubahAmbang(Pengguna $admin, array $batasBawah): int
    {
        $this->pastikanSuperAdmin($admin);

        $urut = ['rendah', 'sedang', 'tinggi', 'kritis'];

        if (array_keys($batasBawah) !== $urut) {
            throw new DomainException('Batas harus berisi level rendah, sedang, tinggi, dan kritis, berurutan.');
        }

        $batasBawah = array_map('intval', $batasBawah);
        $nilai = array_values($batasBawah);

        if ($nilai[0] !== 0 || $nilai !== array_values(array_unique($nilai)) || $nilai !== collect($nilai)->sort()->values()->all()) {
            throw new DomainException('Batas tiap level harus lebih besar dari level di bawahnya. Sedang paling kecil, lalu Tinggi, lalu Kritis.');
        }

        // Ambang boleh diubah kapan saja (keputusan 29 November 2026) dan langsung diterapkan ke semua isu.
        $versi = DB::transaction(function () use ($admin, $batasBawah) {
            $versi = (int) AmbangLevel::max('versi') + 1;

            foreach ($batasBawah as $level => $batas) {
                AmbangLevel::create([
                    'versi' => $versi,
                    'level' => $level,
                    'batas_bawah' => $batas,
                    'berlaku_dari' => now(),
                ]);
            }
            app(SkorEws::class)->lupakan();

            $this->catat($admin, 'konfigurasi.ambang', ['versi' => $versi, 'ambang' => $batasBawah]);

            return $versi;
        });

        // Hitung ulang semua alert di antrean, supaya Simpan tidak menunggu puluhan ribu alert.
        app(LevelOtomatis::class)->terapkanKeSemuaNanti();

        return $versi;
    }

    /**
     * @param  array<string, mixed>  $sesudah
     */
    private function catat(Pengguna $admin, string $aksi, array $sesudah): void
    {
        $this->audit->catat($admin, $aksi, 'konfigurasi', null, null, $sesudah);
    }

    private function pastikanSuperAdmin(Pengguna $admin): void
    {
        if (! $admin->punyaHak(Hak::AdminKonfigurasi)) {
            throw new AuthorizationException('Hanya Super Admin yang dapat mengubah konfigurasi.');
        }
    }
}
