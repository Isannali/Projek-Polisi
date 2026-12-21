<?php

namespace App\Support;

use App\Models\Pengaturan;

/** Nama terbaca dan jenis (internal/eksternal) kode topik: config/kategori.php sebagai bawaan, ditimpa pengaturan 'kategori' dari admin. */
class Kategori
{
    public const KUNCI = 'kategori';

    /** @var array<string, array{label?: string, jenis?: string}>|null */
    private static ?array $semua = null;

    /** Bawaan config digabung timpaan admin; di-memo per proses, dikosongkan setelah simpan (dan tiap tes). */
    public static function semua(): array
    {
        return self::$semua ??= array_replace_recursive(
            config('kategori.topik', []),
            array_map('array_filter', Pengaturan::find(self::KUNCI)?->nilai ?? []), // nilai kosong = pakai bawaan
        );
    }

    public static function lupakan(): void
    {
        self::$semua = null;
    }

    public static function label(?string $kode, string $kosong = 'Tanpa topik'): string
    {
        if ($kode === null || $kode === '') {
            return $kosong;
        }

        return (self::semua()[$kode]['label'] ?? '') ?: ucfirst(str_replace('_', ' ', $kode));
    }

    /** Arti kategori untuk Autonomus; null untuk kode di luar dua belas kategori. */
    public static function definisi(?string $kode): ?string
    {
        return ($kode ? (self::semua()[$kode]['definisi'] ?? '') : '') ?: null;
    }

    /** 'internal', 'eksternal', atau null untuk kode di luar dua belas kategori. */
    public static function jenis(?string $kode): ?string
    {
        return ($kode ? (self::semua()[$kode]['jenis'] ?? '') : '') ?: null;
    }

    /** "Internal"/"Eksternal" untuk teks kecil di samping kategori; kosong bila tidak dikenal. */
    public static function jenisLabel(?string $kode): string
    {
        return ucfirst((string) self::jenis($kode));
    }
}
