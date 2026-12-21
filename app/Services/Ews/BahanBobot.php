<?php

namespace App\Services\Ews;

use App\Jobs\HitungUlangLevel;
use App\Jobs\SiapkanBahanBobot;
use App\Models\AmbangLevel;
use App\Models\Pengaturan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Bahan pratinjau dan analisis bobot: bagian hitungan level yang tidak bergantung pada bobot (LevelOtomatis::bahan),
 * disiapkan sekali untuk semua alert di worker antrean dan disimpan di cache per potongan.
 *
 * Tanpa ini setiap angka bobot yang diketik memuat ulang postingan semua alert di permintaan web (puluhan detik pada
 * 60 ribu alert, lewat batas waktu). Dengan bahan, mencoba satu bobot cukup menghitung ulang skor dan level dari angka
 * yang sudah ada. Bahan disegarkan di belakang bila lebih tua dari SEGAR_MENIT, sementara yang lama tetap dipakai, dan
 * dibangun baru bila parameter, ambang, atau bobot berubah.
 */
class BahanBobot
{
    /** Alert per potongan (satu job, satu entri cache). */
    public const PER_POTONGAN = 2000;

    public const SEGAR_MENIT = 15;

    /** Tanpa kemajuan selama ini, worker antrean dianggap berhenti dan pembangunan dimulai ulang. */
    public const MACET_MENIT = 3;

    private const SIAP = 'bahan-bobot:siap';

    private const BANGUN = 'bahan-bobot:bangun';

    private const SIMPAN_JAM = 2;

    /** Bahan bergantung pada parameter dan ambang; level "sebelum" bergantung pada hitung ulang terakhir. */
    public function versi(): string
    {
        return md5(json_encode([
            (string) Pengaturan::query()->where('kunci', 'like', 'param.%')->max('updated_at'),
            (int) AmbangLevel::max('versi'),
            HitungUlangLevel::status()['putaran'] ?? null,
        ]));
    }

    /**
     * Bahan lengkap untuk versi sekarang, atau null bila belum ada. Bahan yang sudah tua tetap dikembalikan dan
     * disegarkan di belakang.
     *
     * @return array{token: string, versi: string, potongan: int, jumlah: int, dibuat: string}|null
     */
    public function siap(): ?array
    {
        $siap = Cache::get(self::SIAP);
        if (! $siap || $siap['versi'] !== $this->versi()) {
            return null;
        }
        if (Carbon::parse($siap['dibuat'])->lt(now()->subMinutes(self::SEGAR_MENIT))) {
            $this->mulai();
        }

        return $siap;
    }

    /** Mulai membangun bahan, kecuali pembangunan untuk versi yang sama masih bergerak. */
    public function mulai(): void
    {
        $versi = $this->versi();
        $bangun = $this->status();
        if ($bangun && $bangun['versi'] === $versi && $bangun['keadaan'] === 'berjalan'
            && Carbon::parse($bangun['diperbarui'])->gt(now()->subMinutes(self::MACET_MENIT))) {
            return;
        }
        // Beberapa permintaan bersamaan (pratinjau dan analisis dimuat bersama) cukup memulai satu.
        if (! Cache::add('bahan-bobot:kunci-mulai', 1, 10)) {
            return;
        }

        try {
            $token = (string) Str::ulid();
            Cache::put(self::BANGUN, ['token' => $token, 'versi' => $versi, 'keadaan' => 'berjalan', 'diproses' => 0,
                'mulai' => now()->toIso8601String(), 'diperbarui' => now()->toIso8601String()], now()->addHours(self::SIMPAN_JAM));
            SiapkanBahanBobot::dispatch($token, $versi);
        } finally {
            // Permintaan berikutnya melihat pembangunan yang berjalan di BANGUN; kuncinya hanya menutup jeda di atas.
            Cache::forget('bahan-bobot:kunci-mulai');
        }
    }

    /** @return array{token: string, versi: string, keadaan: string, diproses: int, mulai: string, diperbarui: string}|null */
    public function status(): ?array
    {
        return Cache::get(self::BANGUN);
    }

    /** Hitung ulang level sedang berjalan: level "sebelum" belum tetap, jadi pratinjau menunggu sampai selesai. */
    public function hitungUlangBerjalan(): bool
    {
        return in_array(HitungUlangLevel::status()['keadaan'] ?? null, ['menunggu', 'berjalan'], true);
    }

    /** Pembangunan dengan token ini sudah diganti yang lebih baru. */
    public function usang(string $token): bool
    {
        return ($this->status()['token'] ?? null) !== $token;
    }

    /**
     * @param  list<array{0: int, 1: string, 2: float, 3: array<string, mixed>}>  $baris  id, level, skor, bahan
     */
    public function simpanPotongan(string $token, int $nomor, array $baris, int $diproses): void
    {
        Cache::put("bahan-bobot:{$token}:{$nomor}", $baris, now()->addHours(self::SIMPAN_JAM));
        $this->perbarui($token, ['diproses' => $diproses]);
    }

    public function selesai(string $token, string $versi, int $potongan, int $jumlah): void
    {
        $lama = Cache::get(self::SIAP);
        Cache::put(self::SIAP, ['token' => $token, 'versi' => $versi, 'potongan' => $potongan, 'jumlah' => $jumlah,
            'dibuat' => now()->toIso8601String()], now()->addHours(self::SIMPAN_JAM));
        $this->perbarui($token, ['keadaan' => 'selesai', 'diproses' => $jumlah]);
        // Bahan lama tidak dipakai lagi.
        if ($lama && $lama['token'] !== $token) {
            $this->buangPotongan($lama['token'], $lama['potongan']);
        }
    }

    /** Hapus potongan 0 sampai $jumlah - 1 milik token ini dari cache. */
    public function buangPotongan(string $token, int $jumlah): void
    {
        for ($i = 0; $i < $jumlah; $i++) {
            Cache::forget("bahan-bobot:{$token}:{$i}");
        }
    }

    public function gagal(string $token): void
    {
        $this->perbarui($token, ['keadaan' => 'gagal']);
    }

    /**
     * Potongan bahan berurutan. BahanHilang bila sebagian sudah tidak ada di cache (dibersihkan atau kedaluwarsa).
     *
     * @param  array{token: string, potongan: int}  $siap
     * @return \Generator<int, list<array{0: int, 1: string, 2: float, 3: array<string, mixed>}>>
     */
    public function potongan(array $siap): \Generator
    {
        for ($i = 0; $i < $siap['potongan']; $i++) {
            $baris = Cache::get("bahan-bobot:{$siap['token']}:{$i}");
            if ($baris === null) {
                Cache::forget(self::SIAP);
                throw new BahanHilang('Bahan pratinjau bobot sudah tidak lengkap.');
            }
            yield $baris;
        }
    }

    private function perbarui(string $token, array $ubah): void
    {
        $bangun = $this->status();
        if (($bangun['token'] ?? null) === $token) {
            Cache::put(self::BANGUN, $ubah + ['diperbarui' => now()->toIso8601String()] + $bangun, now()->addHours(self::SIMPAN_JAM));
        }
    }
}
