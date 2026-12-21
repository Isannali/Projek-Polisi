<?php

namespace App\Enums;

/**
 * Status tiket (PRD bagian 6). Transisi dan peran yang boleh mengubahnya ada di `transisi()`.
 */
enum StatusTiket: string
{
    case Baru = 'baru';
    case Terkirim = 'terkirim';
    case DalamPenanganan = 'dalam_penanganan';
    case KonfirmasiLapangan = 'konfirmasi_lapangan';
    case MenungguValidasi = 'menunggu_validasi';
    case Dikembalikan = 'dikembalikan';
    case Tertangani = 'tertangani';
    case ButuhInfo = 'butuh_info';
    case Ditolak = 'ditolak';
    case Duplikat = 'duplikat';

    public function label(): string
    {
        return match ($this) {
            self::Baru => 'Baru',
            self::Terkirim => 'Terkirim',
            self::DalamPenanganan => 'Dalam penanganan',
            self::KonfirmasiLapangan => 'Konfirmasi lapangan',
            self::MenungguValidasi => 'Menunggu validasi',
            self::Dikembalikan => 'Dikembalikan',
            self::Tertangani => 'Tertangani',
            self::ButuhInfo => 'Butuh informasi',
            self::Ditolak => 'Ditolak',
            self::Duplikat => 'Duplikat',
        };
    }

    /** Kelas penanda status (`.st-*` di dashboard.css): satu warna per tahap di semua halaman. */
    public function kelas(): string
    {
        return match ($this) {
            self::Terkirim => 'st-sent',
            self::DalamPenanganan, self::KonfirmasiLapangan, self::Dikembalikan => 'st-work',
            self::MenungguValidasi => 'st-check',
            self::Tertangani => 'st-done',
            self::Baru, self::ButuhInfo, self::Ditolak, self::Duplikat => 'st-neutral',
        };
    }

    /** Status akhir: tiket tidak lagi terbuka dan tidak dihitung keterlambatannya. Hanya Tertangani yang memberi poin KPI. */
    public function selesai(): bool
    {
        return in_array($this, [self::Tertangani, self::Ditolak, self::Duplikat], true);
    }

    /** @return list<string> */
    public static function nilaiSelesai(): array
    {
        return [self::Tertangani->value, self::Ditolak->value, self::Duplikat->value];
    }

    /**
     * Daftar transisi yang diizinkan dari status ini: [status_tujuan => hak yang dibutuhkan].
     * Sumber: tabel "Status" dan "Diubah oleh" di PRD bagian 6 (revisi), serta alur fase 4–6.
     * Peran yang punya hak itu secara bawaan ada di enum Hak. Penutupan tetap ditolak untuk
     * pelaksana tiket (R4, R9).
     *
     * @return array<string, Hak>
     */
    public function transisi(): array
    {
        return match ($this) {
            self::Baru => [self::Terkirim->value => Hak::TiketBuat],
            self::Terkirim => [
                self::DalamPenanganan->value => Hak::TiketMulai,
                self::ButuhInfo->value => Hak::TiketButuhInfo,
                self::Ditolak->value => Hak::TiketTolak,
                self::Duplikat->value => Hak::TiketTolak,
            ],
            self::DalamPenanganan => [
                self::KonfirmasiLapangan->value => Hak::TiketKonfirmasi,
                self::MenungguValidasi->value => Hak::TiketAjukan,
                self::ButuhInfo->value => Hak::TiketButuhInfo,
                self::Ditolak->value => Hak::TiketTolak,
                self::Duplikat->value => Hak::TiketTolak,
            ],
            // Informasi tambahan sudah diterima: lanjut ditangani, atau berakhir ditolak atau duplikat.
            self::ButuhInfo => [
                self::DalamPenanganan->value => Hak::TiketButuhInfo,
                self::Ditolak->value => Hak::TiketTolak,
                self::Duplikat->value => Hak::TiketTolak,
            ],
            self::KonfirmasiLapangan => [self::MenungguValidasi->value => Hak::TiketAjukan],
            self::MenungguValidasi => [
                self::Tertangani->value => Hak::TiketValidasi,
                self::Dikembalikan->value => Hak::TiketValidasi,
                self::Ditolak->value => Hak::TiketValidasi,
            ],
            self::Dikembalikan => [
                self::MenungguValidasi->value => Hak::TiketAjukan,
                self::Ditolak->value => Hak::TiketValidasi,
            ],
            // Dibuka lagi dengan alasan tertulis (PRD bagian 6).
            self::Tertangani => [self::DalamPenanganan->value => Hak::TiketBuka],
            self::Ditolak, self::Duplikat => [],
        };
    }

    public function hakUntuk(self $ke): ?Hak
    {
        return $this->transisi()[$ke->value] ?? null;
    }

    public function bolehKe(self $ke): bool
    {
        return array_key_exists($ke->value, $this->transisi());
    }
}
