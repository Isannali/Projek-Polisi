<?php

namespace App\Models;

use App\Enums\Hak;
use App\Enums\PeranKode;
use Illuminate\Database\Eloquent\Model;

/**
 * Peran bawaan R1–R10 dan peran tambahan (kode C1, C2, …) buatan Super Admin. `dasar` menentukan
 * cakupan data; `hak` menentukan apa yang boleh dilakukan (null = bawaan peran dasar).
 */
class Peran extends Model
{
    /** Setara Super Admin (dasar R1) tanpa notifikasi pengambilan data. Kolom kode hanya 4 karakter, jadi bukan 'OWNER'. */
    public const KODE_OWNER = 'OWNR';

    protected $table = 'peran';

    public $timestamps = false;

    protected $fillable = ['kode', 'nama', 'dasar', 'hak', 'hanya_lihat'];

    protected function casts(): array
    {
        return ['dasar' => PeranKode::class, 'hak' => 'array', 'hanya_lihat' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Peran $peran) {
            $peran->dasar ??= PeranKode::from($peran->kode);
        });
        static::saved(fn () => Pengguna::lupakanPeran());
        static::deleted(fn () => Pengguna::lupakanPeran());
    }

    public function bawaan(): bool
    {
        return PeranKode::tryFrom($this->kode) !== null;
    }

    /**
     * @return list<string>
     */
    public function daftarHak(): array
    {
        if ($this->dasar === PeranKode::SuperAdmin || $this->hak === null) {
            return array_column(Hak::bawaan($this->dasar), 'value');
        }

        return $this->hak;
    }

    /** Peran yang boleh ditugaskan ke akun dari halaman admin: peran yang tampil kecuali Super Admin (Owner boleh). */
    public static function bisaDitugaskan(): \Illuminate\Support\Collection
    {
        return self::tampil()->reject(fn (self $p) => $p->dasar === PeranKode::SuperAdmin && $p->kode !== self::KODE_OWNER)->values();
    }

    /** Peran di matriks hak dan form akun: bawaan yang dipilih di config ews.peran_tampil (kosong = semua) dan semua peran tambahan. */
    public static function tampil(): \Illuminate\Support\Collection
    {
        $bawaan = config('ews.peran_tampil');

        return self::berurutan()->filter(fn (self $p) => ! $bawaan || ! $p->bawaan() || in_array($p->kode, $bawaan, true))->values();
    }

    /** Urutan tampil: R1–R10 lalu peran tambahan. */
    public static function berurutan(): \Illuminate\Support\Collection
    {
        return self::all()->sortBy('kode', SORT_NATURAL)->sortBy(fn (self $p) => $p->bawaan() ? 0 : 1)->values();
    }
}
