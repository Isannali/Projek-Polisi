<?php

namespace App\Enums;

enum Platform: string
{
    case TikTok = 'tiktok';
    case Instagram = 'instagram';
    case Facebook = 'facebook';
    case FacebookGroup = 'facebook_group';
    case YouTube = 'youtube';
    case X = 'x';
    case Threads = 'threads';
    case MediaOnline = 'media_online';

    /** Urutan tampil di seluruh UI (acuan: halaman Topik). Bukan urutan pengambilan data; itu tetap cases(). */
    public static function urutan(): array
    {
        return [self::Instagram, self::TikTok, self::Facebook, self::FacebookGroup, self::Threads, self::X, self::YouTube, self::MediaOnline];
    }

    /** Kode string menurut urutan tampil. */
    public static function kodeUrut(): array
    {
        return array_map(fn (self $p) => $p->value, self::urutan());
    }

    /** Urutkan peta/daftar berkunci kode platform menurut urutan tampil; kunci tak dikenal di belakang. */
    public static function urutkan(iterable $peta): array
    {
        $peta = is_array($peta) ? $peta : iterator_to_array($peta);
        $rank = array_flip(self::kodeUrut());
        uksort($peta, fn ($a, $b) => ($rank[$a] ?? 99) <=> ($rank[$b] ?? 99));

        return $peta;
    }

    /** Kode platform yang dicakup nilai filter: 'medsos' (semua kecuali media online), 'lain', atau satu platform (Facebook memuat grupnya). */
    public static function kelompok(?string $nilai): array
    {
        return match ($nilai) {
            null, '' => [],
            'medsos' => array_values(array_diff(self::kodeUrut(), ['media_online'])),
            'lain' => ['media_online'],
            'facebook' => ['facebook', 'facebook_group'],
            default => [$nilai],
        };
    }

    /** Platform media sosial dari host tautan postingan (termasuk subdomain seperti m. dan vt.); null bila bukan media sosial yang didukung. */
    public static function dariTautan(string $url): ?self
    {
        if (! preg_match('#\Ahttps?://#i', $url)) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $peta = ['tiktok.com' => self::TikTok, 'instagram.com' => self::Instagram, 'facebook.com' => self::Facebook, 'fb.com' => self::Facebook,
            'fb.watch' => self::Facebook, 'youtube.com' => self::YouTube, 'youtu.be' => self::YouTube, 'x.com' => self::X, 'twitter.com' => self::X,
            'threads.com' => self::Threads, 'threads.net' => self::Threads];
        foreach ($peta as $domain => $platform) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return $platform;
            }
        }

        return null;
    }

    /** Nama yang tampil ke pengguna; kode tak dikenal dibuat terbaca (garis bawah jadi spasi). */
    public static function label(string $kode): string
    {
        return match ($kode) {
            'medsos' => 'Media sosial', 'lain' => 'Media lain',
            'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'x' => 'X',
            'facebook_group' => 'Facebook grup', 'media_online' => 'Media online',
            default => ucfirst(str_replace('_', ' ', $kode)),
        };
    }
}
