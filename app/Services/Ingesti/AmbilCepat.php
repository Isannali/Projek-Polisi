<?php

namespace App\Services\Ingesti;

use App\Models\PengambilanLog;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Sesi ambil cepat (Ambil data sekarang berbatas 5/10/15 menit) di cache. Memegang kunci siklus yang sama dengan
 * pengambilan lain sejak tombol ditekan. Perintah ambil data baru memotong pengambilan yang sedang berjalan (cepat atau
 * putaran rutin) dan langsung berjalan; hanya pengambilan historis dan impor dataset yang tidak dipotong. Proses yang mati tidak mengunci
 * selamanya: kunci dan sesi kedaluwarsa PROSES_MENIT setelah batas pengambilan.
 */
class AmbilCepat
{
    public const MENIT = [5, 10, 15];

    /** Waktu paling lama untuk memproses hasil setelah pengambilan berhenti. */
    public const PROSES_MENIT = 30;

    public const PESAN_POTONG = 'Dihentikan karena ada perintah ambil data baru.';

    private const KUNCI = 'ews.cepat.sesi';

    private const KUNCI_BERHENTI = 'ews.cepat.berhenti';

    private const KUNCI_POTONG = 'ews.ingest.potong';

    private const AKTIF = ['berjalan', 'memproses'];

    /** @return array{id: string, mulai: string, batas: string, menit: int, user_id: int, kunci: string, status: string, pesan: ?string}|null */
    public function sesi(): ?array
    {
        $sesi = Cache::get(self::KUNCI);
        if (! is_array($sesi)) {
            return null;
        }
        if (in_array($sesi['status'], self::AKTIF, true) && Carbon::parse($sesi['batas'])->addMinutes(self::PROSES_MENIT)->isPast()) {
            return ['status' => 'gagal', 'pesan' => 'Pengambilan terputus sebelum selesai.'] + $sesi;
        }

        return $sesi;
    }

    public function aktif(): bool
    {
        return in_array($this->sesi()['status'] ?? null, self::AKTIF, true);
    }

    /** Null hanya bila pengambilan historis atau impor dataset memegang kunci: tidak ada antrean. $kataKunciId: frasa Specific, null = semua kata kunci aktif. */
    public function mulai(int $menit, int $userId, ?int $kataKunciId = null): ?array
    {
        $this->potongYangBerjalan();
        $kunci = Cache::lock('ews.ingest.siklus', ($menit + self::PROSES_MENIT) * 60);
        if (! $kunci->get()) {
            return null;
        }
        $sesi = [
            'id' => (string) Str::uuid(), 'mulai' => now()->toIso8601String(), 'batas' => now()->addMinutes($menit)->toIso8601String(),
            'menit' => $menit, 'user_id' => $userId, 'kunci' => $kunci->owner(), 'status' => 'berjalan', 'pesan' => null, 'kata_kunci_id' => $kataKunciId,
        ];
        $this->simpan($sesi);

        return $sesi;
    }

    /**
     * Hentikan pengambilan yang sedang berjalan supaya perintah baru bisa langsung jalan; hasil yang sudah terkumpul tetap
     * disimpan prosesnya. False bila yang berjalan historis atau impor dataset: itu tidak dipotong.
     */
    public function potongYangBerjalan(): bool
    {
        // Selama usia kunci siklus; baris yang macet lebih lama dari itu dianggap mati.
        if (PengambilanLog::where('status', 'berjalan')->whereIn('pemicu', ['historis', 'dataset'])->where('mulai', '>', now()->subMinutes(125))->exists()) {
            return false;
        }
        // Dicatat di log saat itu juga supaya laporan dan riwayat menyebutnya; catat() tidak menulis kolom galat saat menutup log.
        // shortcut: siklus yang sudah di sumber terakhir ikut ditandai walau selesai utuh; pindahkan ke titik potong di kumpulkan() bila itu mengganggu.
        PengambilanLog::where('status', 'berjalan')->where('mulai', '>', now()->subMinutes(125))->update(['galat' => self::PESAN_POTONG]);
        if ($this->aktif()) {
            $id = $this->sesi()['id'];
            $this->berhenti($id);
            $this->akhiri($id, 'selesai', self::PESAN_POTONG);
        }
        Cache::put(self::KUNCI_POTONG, now()->toISOString(), now()->addHours(3));
        // Pemilik lama tidak bisa melepas kunci pemilik baru (restoreLock memeriksa pemilik).
        Cache::lock('ews.ingest.siklus')->forceRelease();

        return true;
    }

    /** Ada perintah baru yang memotong sejak $mulai: siklus yang mulai sebelumnya harus berhenti. */
    public function dipotongSejak(CarbonInterface $mulai): bool
    {
        $potong = Cache::get(self::KUNCI_POTONG);

        return is_string($potong) && Carbon::parse($potong)->gt($mulai);
    }

    /** Disimpan terpisah dari sesi supaya tidak tertimpa proses pengambilan yang sedang menulis status. */
    public function berhenti(string $id): void
    {
        Cache::put(self::KUNCI_BERHENTI, array_values(array_unique([...$this->daftarBerhenti(), $id])), now()->addHour());
    }

    public function dimintaBerhenti(string $id): bool
    {
        return in_array($id, $this->daftarBerhenti(), true);
    }

    /** Daftar id sesi yang diminta berhenti; nilai lama berupa satu string dianggap daftar satu id. */
    private function daftarBerhenti(): array
    {
        return array_values((array) Cache::get(self::KUNCI_BERHENTI, []));
    }

    public function akhiri(string $id, string $status, ?string $pesan = null): void
    {
        $sesi = Cache::get(self::KUNCI);
        if (($sesi['id'] ?? null) === $id) {
            $this->simpan(['status' => $status, 'pesan' => $pesan] + $sesi);
        }
    }

    public function lepasKunci(array $sesi): void
    {
        Cache::restoreLock('ews.ingest.siklus', $sesi['kunci'])->release();
    }

    /** Prosesnya sudah mati (kontainer diganti): tandai sesi yang masih tercatat berjalan. */
    public function putus(): void
    {
        if ($this->aktif()) {
            $this->akhiri($this->sesi()['id'], 'gagal', 'Pengambilan terputus sebelum selesai.');
        }
    }

    private function simpan(array $sesi): void
    {
        // 7 hari: hasil terakhir tetap bisa dibuka lagi lewat "Lihat hasil terakhir".
        Cache::put(self::KUNCI, $sesi, now()->addDays(7));
    }
}
