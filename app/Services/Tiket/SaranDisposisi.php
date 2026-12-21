<?php

namespace App\Services\Tiket;

use App\Models\Satuan;
use App\Models\Tiket;

/** Saran penerima dan perintah untuk lembar disposisi: dari autonomus bila sudah siap, selain itu dari topik isu. */
class SaranDisposisi
{
    /** @return array{sumber: string, penerima: list<array{satuan_id: int, bagian: ?string}>, perintah: list<string>} */
    public function untuk(Tiket $tiket, bool $hoaks = false): array
    {
        $saran = $tiket->saran_disposisi;
        if (! $hoaks && is_array($saran) && ! empty($saran['perintah'])) {
            return ['sumber' => 'autonomus', 'penerima' => $saran['penerima'] ?? [], 'perintah' => $saran['perintah']];
        }

        return $this->cadangan($tiket, $hoaks);
    }

    /** @return array{sumber: string, penerima: list<array{satuan_id: int, bagian: ?string}>, perintah: list<string>} */
    private function cadangan(Tiket $tiket, bool $hoaks): array
    {
        $tiket->loadMissing(['satuanTujuan', 'isu']);
        $polda = $tiket->satuanTujuan?->jenis === 'polda' ? $tiket->satuanTujuan : null;
        $polres = $polda ? $this->polresDi($polda, $tiket->isu?->satuan_wilayah_id) : null;
        $penerima = [];

        if ($hoaks) {
            // Polres yang melapor hoaks didahulukan bila masih di bawah Polda ini.
            $pelapor = $tiket->hasilCek()->where('hasil', 'hoax')->latest('id')->first()?->disposisi_id;
            $satuanPelapor = $pelapor ? $tiket->disposisi()->whereKey($pelapor)->first()?->satuan : null;
            $polres = ($polda && $satuanPelapor && $satuanPelapor->parent_id === $polda->id && in_array($satuanPelapor->jenis, TiketService::JENIS_POLRES, true)) ? $satuanPelapor : $polres;
            $polda && $penerima[] = [$polda, 'Bidhumas'];
            $polres && $penerima[] = [$polres, 'Bidhumas'];
            $perintah = config('fungsi.perintah_hoaks');
        } else {
            $kode = config('fungsi.topik')[$tiket->isu?->topik()] ?? $tiket->fungsi ?? null;
            $bagian = config('fungsi.bagian_fungsi')[$kode] ?? null;
            if ($polres) {
                $penerima[] = [$polres, $bagian];
            } elseif ($polda && $bagian !== null) {
                $penerima[] = [$polda, $bagian];
            }
            if ($kode === 'itwasda_propam' && $polres) {
                $penerima[] = [$polda, 'Bidpropam'];
            }
            $umum = config('fungsi.perintah_umum');
            $perintah = [$umum[0], ...(config('fungsi.perintah')[$kode] ?? []), $umum[1]];
        }

        $unik = [];
        foreach ($penerima as [$satuan, $bagian]) {
            $unik[$satuan->id.':'.$bagian] = ['satuan_id' => $satuan->id, 'bagian' => $bagian];
        }

        return ['sumber' => 'cadangan', 'penerima' => array_values($unik), 'perintah' => array_values($perintah)];
    }

    /** Polres di bawah Polda yang memuat wilayah isu: naik lewat induk sampai ketemu. */
    private function polresDi(Satuan $polda, ?int $wilayahId): ?Satuan
    {
        $satuan = $wilayahId ? Satuan::find($wilayahId) : null;
        for ($i = 0; $satuan && $i < 6; $i++, $satuan = $satuan->parent_id ? Satuan::find($satuan->parent_id) : null) {
            if (in_array($satuan->jenis, TiketService::JENIS_POLRES, true) && $satuan->parent_id === $polda->id) {
                return $satuan;
            }
        }

        return null;
    }
}
