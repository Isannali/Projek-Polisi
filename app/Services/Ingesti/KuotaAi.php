<?php

namespace App\Services\Ingesti;

use App\Services\Konfigurasi\ParameterService;
use Illuminate\Support\Facades\Cache;

/**
 * Kuota harian panggilan autonomus (parameter ai_kuota_harian, 0 = tanpa batas). Hari dihitung WIB,
 * sama dengan batas hari KPI. Setiap upaya panggilan dihitung, termasuk yang gagal di penyedia.
 */
class KuotaAi
{
    public function __construct(private readonly ParameterService $parameter) {}

    public function kuota(): int
    {
        return (int) $this->parameter->nilai('ai_kuota_harian');
    }

    public function pemakaianHariIni(): int
    {
        return (int) Cache::store('database')->get($this->kunci(), 0);
    }

    /** Bagian batas kredit harian terjadwal untuk biaya autonomus (USD); 0 = tidak dibatasi biaya. */
    public function batasBiayaUsd(): float
    {
        return ApifyBudget::batasTerjadwalUsd() * min(1.0, max(0.0, (float) config('ews.anggaran_ai.porsi')));
    }

    public function biayaHariIniUsd(): float
    {
        return (int) Cache::store('database')->get($this->kunciBiaya(), 0) / 1_000_000;
    }

    /** Cadangan biaya panggilan yang sedang berjalan: [sepersejuta dolar, id buku_kredit bila memakai jatah manual]. */
    private ?array $cadangan = null;

    /**
     * Catat biaya satu panggilan dari `usage` jawaban penyedia dan lepas cadangan yang diambil ambil(); tanpa `usage`
     * (penyedia menolak) cadangannya dilepas seluruhnya. Selama Ambil data sekarang dan sesi 5/10/15 menit biayanya masuk
     * jatah manual (ApifyBudget), bukan bagian autonomus terjadwal.
     * shortcut: semua token masuk dihitung harga penuh (tanpa potongan cache), jadi angkanya sedikit di atas tagihan.
     * shortcut: jawaban sukses tanpa `usage` melepas cadangannya (biayanya tercatat 0); catat sebesar cadangan bila penyedia yang dipakai tidak mengirim `usage`.
     */
    public function catatBiaya(mixed $usage): void
    {
        [$dicadangkan, $buku] = $this->cadangan ?? [0, null];
        $this->cadangan = null;
        $mikroUsd = is_array($usage) ? $this->mikroUsd((int) ($usage['prompt_tokens'] ?? 0), (int) ($usage['completion_tokens'] ?? 0)) : 0;
        if ($buku !== null || ($mikroUsd > 0 && ApifyBudget::manual())) {
            ApifyBudget::catatManual($mikroUsd / 1_000_000, $buku);
        } elseif ($mikroUsd !== $dicadangkan) {
            $toko = Cache::store('database');
            $toko->add($this->kunciBiaya(), 0, now()->addDays(2));
            $toko->increment($this->kunciBiaya(), $mikroUsd - $dicadangkan);
        }
    }

    /**
     * Catat satu panggilan. False bila kuota atau bagian biaya hari ini sudah habis; panggilan tidak boleh dikirim.
     * $tokenMasuk dan $tokenKeluar: batas atas token panggilan ini. Biayanya dicadangkan dulu baru dibandingkan dengan
     * sisa, jadi panggilan yang berjalan bersamaan tidak bisa melewati bagian biaya; catatBiaya() menggantinya dengan
     * biaya sebenarnya. Panggilan yang putus tanpa jawaban tetap dihitung sebesar cadangannya.
     */
    public function ambil(int $tokenMasuk = 0, int $tokenKeluar = 0): bool
    {
        $toko = Cache::store('database');
        $mikroUsd = $this->mikroUsd($tokenMasuk, $tokenKeluar);
        $buku = null;
        $batasMikro = (int) round($this->batasBiayaUsd() * 1_000_000);
        if (ApifyBudget::manual()) {
            if (($buku = ApifyBudget::cadangkanManual($mikroUsd / 1_000_000)) === null) {
                return false;
            }
        } elseif ($batasMikro > 0) {
            $toko->add($this->kunciBiaya(), 0, now()->addDays(2));
            $terpakai = $mikroUsd > 0 ? (int) $toko->increment($this->kunciBiaya(), $mikroUsd) : (int) $toko->get($this->kunciBiaya(), 0);
            if ($terpakai > $batasMikro || $terpakai - $mikroUsd >= $batasMikro) {
                $toko->decrement($this->kunciBiaya(), $mikroUsd);

                return false;
            }
        } else {
            // Bagian biaya 0 = autonomus terjadwal tidak dibatasi biaya: tidak ada yang dicadangkan.
            $mikroUsd = 0;
        }
        $this->cadangan = [$mikroUsd, $buku];

        $kuota = $this->kuota();
        $toko->add($this->kunci(), 0, now()->addDays(2));
        // Tambah dulu baru bandingkan: dua proses tidak bisa sama-sama lolos di panggilan terakhir.
        if ($toko->increment($this->kunci()) > $kuota && $kuota > 0) {
            $toko->decrement($this->kunci());
            // Ditolak kuota panggilan: cadangan biayanya dikembalikan.
            $this->catatBiaya(null);

            return false;
        }

        return true;
    }

    private function mikroUsd(int $tokenMasuk, int $tokenKeluar): int
    {
        $harga = (array) config('ews.anggaran_ai.harga_usd_per_juta');

        return (int) ceil($tokenMasuk * (float) ($harga['masuk'] ?? 0) + $tokenKeluar * (float) ($harga['keluar'] ?? 0));
    }

    /** Disimpan dalam sepersejuta dolar: token x harga per sejuta token, dan penghitung cache hanya menerima bilangan bulat. */
    private function kunciBiaya(): string
    {
        return 'ai.biaya.'.now('Asia/Jakarta')->toDateString();
    }

    private function kunci(): string
    {
        return 'ai.pemakaian.'.now('Asia/Jakarta')->toDateString();
    }
}
