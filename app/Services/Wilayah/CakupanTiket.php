<?php

namespace App\Services\Wilayah;

use App\Enums\Hak;
use App\Enums\PeranKode;
use App\Models\Isu;
use App\Models\Pengguna;
use App\Models\Satuan;
use App\Models\Tiket;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cakupan data per peran (PRD bagian 4 dan 4.1). Dipakai di API, bukan hanya di tampilan.
 *
 * - Super Admin melihat semua tiket. Cakupan nasional peran lain ditentukan satuan penugasannya, bukan
 *   perannya: R3 Command Center di Mabes melihat semua, R3 di Polda hanya Polda itu dan jajarannya.
 * - R3, R4, R5, R9, R10 melihat tiket di satuannya dan turunannya.
 * - Operator Polda (R2) hanya melihat tiket yang sudah dikirim tepat ke Polda-nya.
 * - Peran lain memerlukan hak lihat tiket (bawaan: R1, R3 sampai R5, R9, R10).
 * - Pengguna dengan beberapa penugasan melihat gabungan cakupan semuanya.
 */
class CakupanTiket
{
    /** Penugasan bercakupan nasional: Super Admin, serta Command Center dan Operator yang ditugaskan di Mabes. */
    public static function nasional(object $item): bool
    {
        return $item->peran === PeranKode::SuperAdmin
            || (in_array($item->peran, [PeranKode::CommandCenter, PeranKode::Operator], true) && $item->cakupan->jenis === 'mabes');
    }

    public function bisaMelihatTiket(Pengguna $pengguna): bool
    {
        return $pengguna->punyaHak(Hak::TiketLihat);
    }

    /** Tiket dalam cakupan peran yang punya hak lihat tiket. */
    public function tiket(Pengguna $pengguna): Builder
    {
        $peran = $pengguna->perananAktif()->filter(fn ($item) => in_array(Hak::TiketLihat->value, $item->hak, true));

        if ($peran->contains(fn ($item) => self::nasional($item))) {
            return Tiket::query();
        }

        return Tiket::query()->where(function (Builder $q) use ($peran) {
            $q->whereRaw('1 = 0');

            foreach ($peran as $item) {
                if ($item->peran === PeranKode::Operator && $item->cakupan->jenis === 'polda') {
                    $q->orWhere(fn (Builder $tiket) => $tiket->where('satuan_tujuan_id', $item->cakupan->id)
                        ->where('status', '!=', 'baru'));
                } else {
                    $q->orWhereIn('satuan_tujuan_id', $this->idSatuanTurunan($item->cakupan));
                }
            }
        });
    }

    /**
     * Isu yang boleh dilihat. R1 serta R2 dan R3 Mabes melihat semua; R2 dan R3 Polda serta peran wilayah
     * hanya melihat isu di satuannya dan turunannya. Isu tanpa wilayah hanya terlihat oleh cakupan nasional.
     */
    /** Pengguna melihat alert seluruh Indonesia, sehingga saringan cakupan alert tidak perlu dipasang. */
    public function isuNasional(Pengguna $pengguna): bool
    {
        return $pengguna->perananAktif()->contains(fn ($item) => self::nasional($item));
    }

    public function isu(Pengguna $pengguna): Builder
    {
        if ($pengguna->perananAktif()->contains(fn ($item) => self::nasional($item))) {
            return Isu::query();
        }

        $query = Isu::query();

        return $query->where(function (Builder $q) use ($pengguna) {
            $q->whereRaw('1 = 0');

            foreach ($pengguna->perananAktif() as $item) {
                if (($item->peran === PeranKode::Operator && $item->cakupan->jenis === 'polda')
                    || in_array($item->peran, [PeranKode::CommandCenter, PeranKode::Supervisor, PeranKode::PiketSpkt, PeranKode::Validator, PeranKode::Pimpinan], true)) {
                    $q->orWhereIn('satuan_wilayah_id', $this->idSatuanTurunan($item->cakupan));
                }
            }
        });
    }

    /**
     * Satuan yang nomor WA-nya boleh dikelola pengguna: Super Admin semua satuan; peran bercakupan Polda
     * hanya turunan Polda-nya. Kosong bagi peran lain (Mabes selain Super Admin, Polres, Polsek).
     */
    public function satuanKelolaWa(Pengguna $pengguna): Builder
    {
        // Super Admin dan Command Center Mabes mengelola semua satuan; peran Polda (termasuk Command Center Polda) hanya di bawah Polda-nya.
        if ($this->kelolaWaNasional($pengguna)) {
            return Satuan::query();
        }

        $poldaPengguna = $pengguna->perananAktif()->filter(fn ($item) => $item->cakupan->jenis === 'polda');

        return Satuan::query()->where(function (Builder $cakupan) use ($poldaPengguna) {
            $cakupan->whereRaw('1 = 0');
            foreach ($poldaPengguna as $item) {
                $cakupan->orWhere('path', 'like', $item->cakupan->path.'%');
            }
        });
    }

    public function bolehKelolaWa(Pengguna $pengguna): bool
    {
        return ! $pengguna->hanyaLihat() && ($this->kelolaWaNasional($pengguna)
            || $pengguna->perananAktif()->contains(fn ($item) => $item->cakupan->jenis === 'polda'));
    }

    private function kelolaWaNasional(Pengguna $pengguna): bool
    {
        return $pengguna->perananAktif()->contains(fn ($item) => $item->peran === PeranKode::SuperAdmin
            || ($item->peran === PeranKode::CommandCenter && $item->cakupan->jenis === 'mabes'));
    }

    public function satuan(Pengguna $pengguna): Builder
    {
        $global = $pengguna->perananAktif()->contains(fn ($item) => self::nasional($item));

        return Satuan::query()
            ->when(! $global, fn (Builder $query) => $query->where(function (Builder $cakupan) use ($pengguna) {
                $cakupan->whereRaw('1 = 0');
                foreach ($pengguna->perananAktif() as $item) {
                    $cakupan->orWhere('path', 'like', $item->cakupan->path.'%');
                }
            }));
    }

    /**
     * @return list<int>
     */
    public function idSatuanTurunan(Satuan $satuan): array
    {
        return Satuan::query()->denganTurunan($satuan)->pluck('id')->all();
    }
}
